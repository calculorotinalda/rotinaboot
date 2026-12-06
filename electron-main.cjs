'use strict';

const { app, BrowserWindow, ipcMain, dialog } = require('electron');
const path = require('path');
const { execFile, spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const macosBurner = require('./macos-burner.cjs');

// ─── Edição da Aplicação ('windows' | 'macos') ────────────────────────────────
const pkgMeta = (() => {
  try {
    return JSON.parse(fs.readFileSync(path.join(__dirname, 'package.json'), 'utf8'));
  } catch {
    return {};
  }
})();
const APP_EDITION = process.env.ROTINABOOT_EDITION || pkgMeta.rotinabootEdition || 'windows';

// ─── Estado Global ────────────────────────────────────────────────────────────
let mainWindow = null;
let burnProcess = null; // referência ao processo filho ativo
let cancelRequested = false;

// ─── Caminhos de Executáveis Windows (evita dependência de cmd.exe / COMSPEC) ─
function getSystemRoot() {
  return process.env.SystemRoot || process.env.WINDIR || 'C:\\Windows';
}

function resolveWindowsExe(relativeSubPath, fallbackName) {
  const full = path.join(getSystemRoot(), relativeSubPath);
  if (fs.existsSync(full)) return full;
  return fallbackName;
}

function getPowerShellExe() {
  const winPs = path.join(
    getSystemRoot(),
    'System32',
    'WindowsPowerShell',
    'v1.0',
    'powershell.exe'
  );
  if (fs.existsSync(winPs)) return winPs;
  return 'powershell.exe';
}

function getDiskpartExe() {
  return resolveWindowsExe('System32\\diskpart.exe', 'diskpart.exe');
}

function getRobocopyExe() {
  return resolveWindowsExe('System32\\robocopy.exe', 'robocopy.exe');
}

function getDismExe() {
  return resolveWindowsExe('System32\\dism.exe', 'dism.exe');
}

function runPowerShell(script, timeout = 30000) {
  return new Promise((resolve, reject) => {
    const wrappedScript = `$ProgressPreference = 'SilentlyContinue'\n[Console]::OutputEncoding = [System.Text.Encoding]::UTF8\n${script}`;
    const encoded = Buffer.from(wrappedScript, 'utf16le').toString('base64');
    const psExe = getPowerShellExe();

    execFile(
      psExe,
      [
        '-NoProfile',
        '-NonInteractive',
        '-ExecutionPolicy',
        'Bypass',
        '-EncodedCommand',
        encoded,
      ],
      {
        timeout,
        windowsHide: true,
        maxBuffer: 10 * 1024 * 1024,
      },
      (err, stdout, stderr) => {
        if (err) {
          return reject(new Error(stderr?.trim() || err.message));
        }
        resolve((stdout || '').trim());
      }
    );
  });
}

function execFileAsync(file, args, options = {}) {
  return new Promise((resolve, reject) => {
    execFile(
      file,
      args,
      {
        windowsHide: true,
        maxBuffer: 10 * 1024 * 1024,
        ...options,
      },
      (err, stdout, stderr) => {
        if (err) return reject(new Error((stderr || stdout || err.message).trim()));
        resolve((stdout || '').trim());
      }
    );
  });
}

// ─── Criação da Janela ────────────────────────────────────────────────────────
function createWindow() {
  const iconFile = APP_EDITION === 'macos' ? 'icon-macos.ico' : 'icon.ico';
  const iconPath = path.join(__dirname, 'public', iconFile);
  const windowOpts = {
    width: 560,
    height: 860,
    minWidth: 520,
    minHeight: 740,
    resizable: true,
    autoHideMenuBar: true,
    title: APP_EDITION === 'macos' ? 'RotinaBoot macOS' : 'RotinaBoot Pro',
    webPreferences: {
      nodeIntegration: false,
      contextIsolation: true,
      preload: path.join(__dirname, 'electron-preload.cjs'),
    },
  };

  if (fs.existsSync(iconPath)) {
    windowOpts.icon = iconPath;
  }

  mainWindow = new BrowserWindow(windowOpts);

  if (process.env.NODE_ENV === 'development') {
    mainWindow.loadURL('http://localhost:3000');
  } else {
    mainWindow.loadFile(path.join(__dirname, 'dist', 'index.html'));
  }
}

app.whenReady().then(createWindow);

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit();
});

// ─── Helper: enviar progresso para o renderer ─────────────────────────────────
function sendProgress(percent, message, type = 'info', done = false) {
  if (mainWindow && !mainWindow.isDestroyed()) {
    mainWindow.webContents.send('burn-progress', { percent, message, type, done });
  }
}

// ─── IPC: Informação do Sistema ───────────────────────────────────────────────
ipcMain.handle('get-system-info', async () => {
  let username = 'User';
  try {
    username = os.userInfo().username || process.env.USERNAME || 'User';
  } catch {
    username = process.env.USERNAME || 'User';
  }

  return {
    username,
    version: app.getVersion(),
    platform: process.platform,
    edition: APP_EDITION,
  };
});

// ─── IPC: Listar Drives USB (Windows via PowerShell Storage + CIM, sem cmd.exe)
ipcMain.handle('list-drives', async () => {
  if (process.platform === 'win32') {
    return listWindowsUsbDrives();
  }
  return listUnixUsbDrives();
});

async function listWindowsUsbDrives() {
  const psScript = `
$ErrorActionPreference = 'SilentlyContinue'
$sysLetter = ($env:SystemDrive -replace ':', '').Trim()
$systemDiskNumbers = @()

try {
  $sysPart = Get-Partition -DriveLetter $sysLetter
  if ($sysPart) { $systemDiskNumbers += [int]$sysPart.DiskNumber }
} catch {}

$results = @{}

# Estratégia 1: Módulo Storage (Get-Disk)
try {
  $disks = @(Get-Disk | Where-Object {
    ($_.BusType -in @('USB', 'SD', 'MMC') -or $_.IsRemovable -eq $true) -and
    (-not $_.IsSystem) -and
    (-not $_.IsBoot) -and
    ($_.Size -gt 0) -and
    ($systemDiskNumbers -notcontains [int]$_.Number)
  })

  foreach ($d in $disks) {
    $num = [int]$d.Number
    $parts = @(Get-Partition -DiskNumber $num | Where-Object { $_.DriveLetter })
    $letters = @($parts | ForEach-Object { "$($_.DriveLetter):" } | Select-Object -Unique)
    $volLabels = @($parts | ForEach-Object {
      (Get-Volume -DriveLetter $_.DriveLetter).FileSystemLabel
    } | Where-Object { -not [string]::IsNullOrWhiteSpace($_) } | Select-Object -Unique)

    $results[$num] = [PSCustomObject]@{
      Number       = $num
      FriendlyName = [string]$d.FriendlyName
      Size         = [int64]$d.Size
      BusType      = [string]$d.BusType
      Letters      = $letters
      VolumeLabel  = [string]($volLabels | Select-Object -First 1)
    }
  }
} catch {}

# Estratégia 2: CIM Win32_DiskDrive (fallback e complemento)
try {
  $cimDisks = @(Get-CimInstance -ClassName Win32_DiskDrive | Where-Object {
    ($_.InterfaceType -eq 'USB' -or $_.MediaType -match 'Removable|External') -and
    ($_.Size -gt 0)
  })

  foreach ($cd in $cimDisks) {
    $num = [int]$cd.Index
    if ($systemDiskNumbers -contains $num) { continue }
    if ($results.ContainsKey($num)) { continue }

    $letters = @()
    $volLabel = ''
    try {
      $parts = @(Get-CimAssociatedInstance -InputObject $cd -ResultClassName Win32_DiskPartition)
      foreach ($p in $parts) {
        $lds = @(Get-CimAssociatedInstance -InputObject $p -ResultClassName Win32_LogicalDisk)
        foreach ($ld in $lds) {
          if ($ld.DeviceID) {
            if ($ld.DeviceID -ieq $env:SystemDrive) {
              $systemDiskNumbers += $num
            } else {
              $letters += [string]$ld.DeviceID
              if (-not $volLabel -and $ld.VolumeName) { $volLabel = [string]$ld.VolumeName }
            }
          }
        }
      }
    } catch {}

    if ($systemDiskNumbers -contains $num) { continue }

    $results[$num] = [PSCustomObject]@{
      Number       = $num
      FriendlyName = [string]($cd.Model -replace '\\s+USB Device$', '')
      Size         = [int64]$cd.Size
      BusType      = if ($cd.InterfaceType) { [string]$cd.InterfaceType } else { 'USB' }
      Letters      = @($letters | Select-Object -Unique)
      VolumeLabel  = $volLabel
    }
  }
} catch {}

$ordered = @($results.Values | Sort-Object Number)
if ($ordered.Count -eq 0) {
  '[]'
} else {
  $ordered | ConvertTo-Json -Compress -Depth 4
}
`;

  try {
    const stdout = await runPowerShell(psScript, 25000);
    if (!stdout) return [];

    // Extrair o JSON (ignorar eventuais linhas de aviso)
    const jsonStart = stdout.search(/[\[{]/);
    if (jsonStart === -1) return [];
    const parsedRaw = JSON.parse(stdout.slice(jsonStart));
    const list = Array.isArray(parsedRaw) ? parsedRaw : [parsedRaw];

    return list
      .filter((d) => d && typeof d.Number === 'number' && d.Size > 0)
      .map((d) => {
        const sizeGB = (d.Size / 1024 ** 3).toFixed(1);
        const letters = Array.isArray(d.Letters)
          ? d.Letters.filter(Boolean)
          : d.Letters
            ? [String(d.Letters)]
            : [];
        const lettersStr = letters.length > 0 ? `(${letters.join(', ')})` : '';
        const model = (d.FriendlyName || `Disco ${d.Number}`).trim();
        const volLabel = (d.VolumeLabel || '').trim();

        let displayLabel = model;
        if (volLabel && lettersStr) {
          displayLabel = `${volLabel} ${lettersStr} — ${model}`;
        } else if (lettersStr) {
          displayLabel = `${lettersStr} ${model}`;
        } else if (volLabel) {
          displayLabel = `${volLabel} — ${model}`;
        }

        return {
          index: d.Number,
          label: displayLabel,
          model,
          volumeLabel: volLabel,
          letters,
          busType: d.BusType || 'USB',
          size: `${sizeGB} GB`,
          sizeBytes: d.Size,
          path: `\\\\.\\PhysicalDrive${d.Number}`,
        };
      });
  } catch (err) {
    console.error('Erro ao listar drives USB (Windows):', err);
    return [];
  }
}

async function listUnixUsbDrives() {
  try {
    const stdout = await execFileAsync('lsblk', [
      '-J',
      '-o',
      'NAME,SIZE,RM,TRAN,VENDOR,MODEL',
    ]);
    const data = JSON.parse(stdout);
    return (data.blockdevices || [])
      .filter((d) => d.rm === true || d.rm === '1' || d.tran === 'usb')
      .map((d, idx) => ({
        index: idx,
        label: `${d.vendor || ''} ${d.model || d.name}`.trim(),
        model: `${d.vendor || ''} ${d.model || d.name}`.trim(),
        volumeLabel: '',
        letters: [],
        busType: d.tran || 'USB',
        size: d.size,
        sizeBytes: 0,
        path: `/dev/${d.name}`,
      }));
  } catch {
    return [];
  }
}

// ─── IPC: Selecionar ficheiro ISO / DMG ───────────────────────────────────────
ipcMain.handle('select-iso', async () => {
  const isMacEdition = APP_EDITION === 'macos';
  const result = await dialog.showOpenDialog(mainWindow, {
    title: isMacEdition ? 'Selecionar Imagem macOS (.dmg / .iso)' : 'Selecionar Imagem ISO',
    filters: isMacEdition
      ? [
          { name: 'Imagens macOS (.dmg, .iso, .img, .cdr)', extensions: ['dmg', 'iso', 'img', 'cdr', 'raw'] },
          { name: 'Todos os ficheiros', extensions: ['*'] },
        ]
      : [{ name: 'Imagens de Disco', extensions: ['iso', 'img'] }],
    properties: ['openFile'],
  });
  if (result.canceled || result.filePaths.length === 0) return null;
  return result.filePaths[0];
});

// ─── IPC: Selecionar pasta EFI (OpenCore / Clover) ────────────────────────────
ipcMain.handle('select-efi-folder', async () => {
  const result = await dialog.showOpenDialog(mainWindow, {
    title: 'Selecionar Pasta EFI (OpenCore / Clover)',
    properties: ['openDirectory'],
  });
  if (result.canceled || result.filePaths.length === 0) return null;
  return result.filePaths[0];
});

// ─── IPC: Inspecionar imagem macOS (.dmg / .iso) ──────────────────────────────
ipcMain.handle('inspect-macos-image', async (_event, imagePath) => {
  try {
    if (!imagePath || !fs.existsSync(imagePath)) return null;
    const info = macosBurner.inspectMacosImage(imagePath);
    return {
      fileName: info.fileName,
      ext: info.ext,
      fileSize: info.fileSize,
      uncompressedSize: info.uncompressedSize,
      format: info.format,
      formatLabel: info.formatLabel,
      codecs: info.codecs,
      partitions: info.partitions,
      nativeZlibStreamSupported: info.nativeZlibStreamSupported,
    };
  } catch (err) {
    return { error: err.message || String(err) };
  }
});

// ─── IPC: Cancelar operação ───────────────────────────────────────────────────
ipcMain.on('cancel-burn', () => {
  cancelRequested = true;
  if (burnProcess) {
    try {
      burnProcess.kill('SIGTERM');
    } catch {}
  }
});

// ─── IPC: Formatar e Gravar ISO / DMG na Pen USB ──────────────────────────────
ipcMain.on('format-and-burn', async (_event, opts) => {
  const {
    isoPath,
    drivePath,
    partitionScheme,
    targetSystem,
    fileSystem,
    volumeLabel,
    windowsOptions,
    macosOptions,
    edition,
  } = opts;
  cancelRequested = false;

  const isWindows = process.platform === 'win32';
  const targetEdition = edition || APP_EDITION;

  try {
    if (!fs.existsSync(isoPath)) {
      sendProgress(0, `Erro: Ficheiro de imagem não encontrado: ${isoPath}`, 'error', true);
      return;
    }

    sendProgress(2, 'A verificar imagem...', 'info');
    const isoStat = fs.statSync(isoPath);
    const isoSizeMB = (isoStat.size / (1024 * 1024)).toFixed(0);
    sendProgress(5, `Imagem verificada: ${isoSizeMB} MB`, 'success');

    if (cancelRequested) {
      sendProgress(0, 'Operação cancelada.', 'error', true);
      return;
    }

    if (isWindows) {
      if (targetEdition === 'macos' || path.extname(isoPath).toLowerCase() === '.dmg') {
        await burnMacosWindows({
          imagePath: isoPath,
          drivePath,
          fileSystem,
          volumeLabel,
          macosOptions: macosOptions || {},
        });
      } else {
        await burnWindows({
          isoPath,
          drivePath,
          partitionScheme,
          targetSystem,
          fileSystem,
          volumeLabel,
          windowsOptions: windowsOptions || {},
        });
      }
    } else {
      await burnUnix({
        isoPath,
        drivePath,
        partitionScheme,
        fileSystem,
        volumeLabel,
      });
    }
  } catch (err) {
    sendProgress(0, `Erro fatal: ${err.message || err}`, 'error', true);
  }
});

// ─── Windows -> macOS (.dmg / .iso): Gravação Raw / UDIF ou Modo Híbrido ──────
async function burnMacosWindows({
  imagePath,
  drivePath,
  fileSystem,
  volumeLabel,
  macosOptions,
}) {
  const diskNumber = String(drivePath || '').replace(/\D/g, '');
  if (!diskNumber) {
    sendProgress(
      0,
      `Erro: Não foi possível extrair o número do disco de: ${drivePath}`,
      'error',
      true
    );
    return;
  }

  const writeMode = macosOptions.writeMode || 'raw'; // 'raw' | 'extract'
  const autoDecompressDmg = macosOptions.autoDecompressDmg !== false;
  const verifyWrite = Boolean(macosOptions.verifyWrite);
  const createEfiPartition = macosOptions.createEfiPartition !== false;
  const injectEfi = Boolean(macosOptions.injectEfi && macosOptions.efiFolderPath);
  const efiFolderPath = macosOptions.efiFolderPath || '';

  const imageInfo = macosBurner.inspectMacosImage(imagePath);
  sendProgress(
    7,
    `Formato detetado: ${imageInfo.formatLabel} (${(imageInfo.uncompressedSize / 1024 ** 3).toFixed(2)} GB)`,
    'info'
  );

  if (writeMode === 'extract') {
    // Modo Híbrido: GPT + Partição EFI (FAT32) + Partição Principal (exFAT/FAT32)
    sendProgress(
      12,
      `Modo Híbrido macOS: a criar GPT${createEfiPartition ? ' + ESP 200MB' : ''} + ${fileSystem} no Disco ${diskNumber}...`,
      'info'
    );

    const driveLetter = await macosBurner.formatHybridMacosUsb({
      diskNumber: Number(diskNumber),
      fileSystem,
      volumeLabel,
      createEfiPartition,
      runPowerShell,
    });

    if (!driveLetter) {
      sendProgress(0, 'Erro: Não foi possível detetar a letra da unidade formatada.', 'error', true);
      return;
    }

    sendProgress(32, `Unidade macOS pronta em ${driveLetter}:\\. A extrair imagem...`, 'success');

    let copied = false;
    if (path.extname(imagePath).toLowerCase() === '.iso') {
      copied = await mountAndCopy(imagePath, driveLetter, fileSystem);
    }
    if (!copied) {
      if (cancelRequested) {
        sendProgress(0, 'Operação cancelada.', 'error', true);
        return;
      }
      const extractedOk = await extractISODirect(imagePath, driveLetter, fileSystem);
      if (!extractedOk) return;
    }

    if (injectEfi && !cancelRequested) {
      await macosBurner.injectEfiFolderToUsb({
        diskNumber: Number(diskNumber),
        efiFolderPath,
        runPowerShell,
        sendProgress,
      });
    }

    if (!cancelRequested) {
      sendProgress(100, 'Pen USB macOS (Modo Híbrido) criada com sucesso!', 'success', true);
    }
    return;
  }

  // ── Modo Raw / Bloco-a-Bloco (Recomendado para .dmg e .iso de macOS) ──
  const devicePath = `\\\\.\\PhysicalDrive${diskNumber}`;
  const diskSizeBytes = await macosBurner.prepareDiskForRawWrite({
    diskNumber: Number(diskNumber),
    runPowerShell,
    getDiskpartExe,
    sendProgress,
  });

  if (cancelRequested) {
    sendProgress(0, 'Operação cancelada.', 'error', true);
    return;
  }

  // Aguardar libertação de handles pelo Windows após limpar o disco
  await sleep(1200);

  let cleanupPath = null;
  try {
    if (imageInfo.format === 'udif-dmg' && autoDecompressDmg) {
      if (imageInfo.nativeZlibStreamSupported) {
        sendProgress(
          18,
          `A descomprimir UDIF .DMG em fluxo direto para Disco ${diskNumber}...`,
          'info'
        );
        await macosBurner.streamUdifDmgToDisk({
          imageInfo,
          devicePath,
          diskSizeBytes,
          verifyWrite,
          sendProgress,
          isCancelled: () => cancelRequested,
        });
      } else {
        const converted = await macosBurner.convertExoticDmgToRaw({
          imagePath,
          findSevenZip,
          sendProgress,
          setBurnProcess: (p) => {
            burnProcess = p;
          },
          isCancelled: () => cancelRequested,
        });
        cleanupPath = converted.cleanupPath;
        await macosBurner.streamRawFileToDisk({
          sourcePath: converted.rawPath,
          devicePath,
          diskSizeBytes,
          verifyWrite,
          sendProgress,
          isCancelled: () => cancelRequested,
        });
      }
    } else {
      sendProgress(18, `A gravar imagem bloco-a-bloco para Disco ${diskNumber}...`, 'info');
      await macosBurner.streamRawFileToDisk({
        sourcePath: imagePath,
        devicePath,
        diskSizeBytes,
        verifyWrite,
        sendProgress,
        isCancelled: () => cancelRequested,
      });
    }
  } finally {
    if (cleanupPath) {
      try {
        fs.rmSync(cleanupPath, { recursive: true, force: true });
      } catch {}
    }
  }

  if (cancelRequested) {
    sendProgress(0, 'Operação cancelada.', 'error', true);
    return;
  }

  // Atualizar cache de disco do Windows após escrita raw
  sendProgress(96, 'A atualizar tabela de partições do sistema...', 'info');
  try {
    await runPowerShell(
      `Update-HostStorageCache -ErrorAction SilentlyContinue; Update-Disk -Number ${Number(diskNumber)} -ErrorAction SilentlyContinue`,
      20000
    );
  } catch {}

  if (injectEfi) {
    await macosBurner.injectEfiFolderToUsb({
      diskNumber: Number(diskNumber),
      efiFolderPath,
      runPowerShell,
      sendProgress,
    });
  }

  sendProgress(100, 'Pen USB macOS criada com sucesso!', 'success', true);
}

// ─── Windows: Diskpart + Montagem/Extração + Personalização Windows ──────────
async function burnWindows({
  isoPath,
  drivePath,
  partitionScheme,
  targetSystem,
  fileSystem,
  volumeLabel,
  windowsOptions,
}) {
  const diskNumber = String(drivePath || '').replace(/\D/g, '');
  if (!diskNumber) {
    sendProgress(
      0,
      `Erro: Não foi possível extrair o número do disco de: ${drivePath}`,
      'error',
      true
    );
    return;
  }

  sendProgress(
    8,
    `Disco alvo: Disk ${diskNumber} | Esquema: ${partitionScheme} (${targetSystem}) | FS: ${fileSystem}`,
    'info'
  );

  const fsMap = { FAT32: 'FAT32', NTFS: 'NTFS', exFAT: 'exFAT' };
  const fsType = fsMap[fileSystem] || 'FAT32';
  const labelSafe = (volumeLabel || 'BOOTUSB')
    .replace(/[^A-Za-z0-9 _-]/g, '')
    .substring(0, 11)
    .trim() || 'BOOTUSB';

  sendProgress(12, `A limpar e formatar unidade USB (Disco ${diskNumber}, ${partitionScheme}/${fsType})...`, 'info');

  let driveLetter = null;
  try {
    driveLetter = await formatWindowsUsbDrive({
      diskNumber: Number(diskNumber),
      partitionScheme,
      fileSystem: fsType,
      volumeLabel: labelSafe,
    });
  } catch (psErr) {
    if (cancelRequested) {
      sendProgress(0, 'Operação cancelada.', 'error', true);
      return;
    }

    // Fallback: limpar com diskpart e voltar a inicializar via PowerShell Storage API
    sendProgress(
      16,
      `Aviso: a tentar limpeza profunda com Diskpart (${psErr.message})...`,
      'warn'
    );

    const cleanScript = [
      'rescan',
      `select disk ${diskNumber}`,
      'attributes disk clear readonly',
      'clean',
      'exit',
    ].join('\r\n');
    const scriptPath = path.join(os.tmpdir(), `rotinaboot_clean_${Date.now()}.txt`);
    fs.writeFileSync(scriptPath, cleanScript, 'ascii');

    try {
      await new Promise((resolve, reject) => {
        burnProcess = execFile(
          getDiskpartExe(),
          ['/s', scriptPath],
          { timeout: 120000, windowsHide: true },
          (err, stdout, stderr) => {
            burnProcess = null;
            if (cancelRequested) return reject(new Error('Cancelado'));
            if (err) {
              return reject(
                new Error(`Diskpart clean falhou: ${(stderr || stdout || err.message).trim()}`)
              );
            }
            resolve();
          }
        );
      });
    } finally {
      try {
        fs.unlinkSync(scriptPath);
      } catch {}
    }

    if (cancelRequested) {
      sendProgress(0, 'Operação cancelada.', 'error', true);
      return;
    }

    await sleep(1500);
    sendProgress(22, `A inicializar Disco ${diskNumber} como ${partitionScheme} e formatar (${fsType})...`, 'info');

    driveLetter = await formatWindowsUsbDrive({
      diskNumber: Number(diskNumber),
      partitionScheme,
      fileSystem: fsType,
      volumeLabel: labelSafe,
      skipClearIfRaw: true,
    });
  }

  if (cancelRequested) {
    sendProgress(0, 'Operação cancelada.', 'error', true);
    return;
  }

  sendProgress(28, 'Formatação concluída. A verificar letra da unidade...', 'success');

  // Garantir letra da unidade atribuída
  if (!driveLetter) {
    for (let attempt = 0; attempt < 6; attempt++) {
      await sleep(1200);
      driveLetter = await findDriveLetter(diskNumber);
      if (driveLetter) break;
    }
  }

  if (!driveLetter) {
    sendProgress(
      0,
      'Erro: Não foi possível detetar a letra da unidade formatada.',
      'error',
      true
    );
    return;
  }

  sendProgress(32, `Unidade montada em ${driveLetter}:\\. A montar imagem ISO...`, 'success');

  const mountedOk = await mountAndCopy(isoPath, driveLetter, fileSystem);
  if (!mountedOk) {
    if (cancelRequested) {
      sendProgress(0, 'Operação cancelada.', 'error', true);
      return;
    }
    const extractedOk = await extractISODirect(isoPath, driveLetter, fileSystem);
    if (!extractedOk) return;
  }

  if (cancelRequested) {
    sendProgress(0, 'Operação cancelada.', 'error', true);
    return;
  }

  // Aplicar opções de "Experiência do Utilizador Windows" se aplicável
  await applyWindowsCustomizations(driveLetter, windowsOptions);

  if (cancelRequested) {
    sendProgress(0, 'Operação cancelada.', 'error', true);
    return;
  }

  // Aplicar sector de boot para BIOS / MBR
  if (partitionScheme === 'MBR' || targetSystem === 'BIOS') {
    sendProgress(96, 'A finalizar configuração de arranque...', 'info');
    try {
      await applyBootSector(driveLetter);
    } catch {}
  }

  sendProgress(100, 'Pen USB bootável criada com sucesso!', 'success', true);
}

// Formatar unidade USB via PowerShell Storage API (evita erro do Diskpart "The disk you specified is not MBR formatted")
async function formatWindowsUsbDrive({
  diskNumber,
  partitionScheme,
  fileSystem,
  volumeLabel,
  skipClearIfRaw = false,
}) {
  const style = partitionScheme === 'MBR' ? 'MBR' : 'GPT';
  const safeLabel = String(volumeLabel || 'BOOTUSB').replace(/'/g, "''");
  const script = `
$ErrorActionPreference = 'Stop'
$diskNum = ${Number(diskNumber)}
$targetStyle = '${style}'
$fsType = '${fileSystem}'
$label = '${safeLabel}'

Update-HostStorageCache -ErrorAction SilentlyContinue
$disk = Get-Disk -Number $diskNum
if ($disk.IsSystem -or $disk.IsBoot) {
  throw "Proteção ativa: o Disco $diskNum é o disco do sistema."
}
if ($disk.IsOffline) {
  Set-Disk -Number $diskNum -IsOffline $false
}
if ($disk.IsReadOnly) {
  Set-Disk -Number $diskNum -IsReadOnly $false
}

# Limpar tabela de partições existente
if ($disk.PartitionStyle -ne 'RAW') {
  Clear-Disk -Number $diskNum -RemoveData -RemoveOEM -Confirm:$false
  Start-Sleep -Milliseconds 1200
  Update-Disk -Number $diskNum -ErrorAction SilentlyContinue
} elseif (-not $${skipClearIfRaw ? 'true' : 'false'}) {
  Update-Disk -Number $diskNum -ErrorAction SilentlyContinue
}

# Inicializar diretamente como GPT ou MBR
$disk = Get-Disk -Number $diskNum
if ($disk.PartitionStyle -eq 'RAW') {
  Initialize-Disk -Number $diskNum -PartitionStyle $targetStyle -Confirm:$false
  Start-Sleep -Milliseconds 800
} elseif ($disk.PartitionStyle -ne $targetStyle) {
  Clear-Disk -Number $diskNum -RemoveData -RemoveOEM -Confirm:$false
  Start-Sleep -Milliseconds 1200
  Initialize-Disk -Number $diskNum -PartitionStyle $targetStyle -Confirm:$false
  Start-Sleep -Milliseconds 800
}

# Criar partição primária (respeitando limite 32GB de FAT32 nativo no Windows)
$disk = Get-Disk -Number $diskNum
$maxFat32 = [int64]34359738368
$partParams = @{
  DiskNumber        = $diskNum
  AssignDriveLetter = $true
}
if ($fsType -eq 'FAT32' -and $disk.LargestFreeExtent -gt $maxFat32) {
  $partParams['Size'] = [int64]34358689792
} else {
  $partParams['UseMaximumSize'] = $true
}
if ($targetStyle -eq 'MBR') {
  $partParams['IsActive'] = $true
}

$part = New-Partition @partParams
Start-Sleep -Milliseconds 1000

$part = Get-Partition -DiskNumber $diskNum -PartitionNumber $part.PartitionNumber
if (-not $part.DriveLetter) {
  $part | Add-PartitionAccessPath -AssignDriveLetter
  Start-Sleep -Milliseconds 800
  $part = Get-Partition -DiskNumber $diskNum -PartitionNumber $part.PartitionNumber
}

Format-Volume -Partition $part -FileSystem $fsType -NewFileSystemLabel $label -Confirm:$false -Force | Out-Null
Start-Sleep -Milliseconds 800

if ($part.DriveLetter) {
  [string]$part.DriveLetter
}
`;

  const out = await runPowerShell(script, 180000);
  const letter = (out || '').replace(/[^A-Za-z]/g, '').toUpperCase();
  return letter.length === 1 ? letter : null;
}

// Encontrar letra da drive pelo número do disco
async function findDriveLetter(diskNumber) {
  try {
    const out = await runPowerShell(
      `$p = Get-Partition -DiskNumber ${Number(diskNumber)} | Where-Object { $_.DriveLetter } | Select-Object -First 1; if ($p) { [string]$p.DriveLetter }`,
      15000
    );
    const letter = out.replace(/[^A-Za-z]/g, '').toUpperCase();
    return letter.length === 1 ? letter : null;
  } catch {
    return null;
  }
}

// Montar ISO e copiar conteúdo para a drive USB
async function mountAndCopy(isoPath, driveLetter, fileSystem) {
  if (cancelRequested) return false;

  const escapedIso = isoPath.replace(/'/g, "''");
  const mountScript = `
$imagePath = '${escapedIso}'
$img = Get-DiskImage -ImagePath $imagePath -ErrorAction SilentlyContinue
if (-not $img -or -not $img.Attached) {
  $img = Mount-DiskImage -ImagePath $imagePath -StorageType ISO -PassThru
}
Start-Sleep -Milliseconds 800
$vol = $img | Get-Volume | Where-Object { $_.DriveLetter } | Select-Object -First 1
if ($vol) { [string]$vol.DriveLetter }
`;

  let isoLetter = null;
  try {
    const out = await runPowerShell(mountScript, 60000);
    const letter = out.replace(/[^A-Za-z]/g, '').toUpperCase();
    if (letter.length === 1) isoLetter = letter;
  } catch (err) {
    sendProgress(35, `Aviso ao montar ISO: ${err.message}`, 'warn');
  }

  if (!isoLetter) {
    sendProgress(36, 'Montagem nativa indisponível. A tentar extração via 7-Zip...', 'warn');
    return false;
  }

  sendProgress(40, `ISO montada em ${isoLetter}:\\. A copiar ficheiros...`, 'success');

  try {
    await copySourceToUsb(`${isoLetter}:\\`, `${driveLetter}:\\`, fileSystem);
  } finally {
    await dismountISO(isoPath);
  }

  return true;
}

// Copiar diretório de origem (ISO montada ou extraída) para a USB com suporte a install.wim > 4GB em FAT32
async function copySourceToUsb(sourceRoot, targetRoot, fileSystem) {
  const installWimPath = path.join(sourceRoot, 'sources', 'install.wim');
  const FAT32_MAX_BYTES = 4294967295; // 4 GiB - 1
  let needSplitWim = false;

  if (fileSystem === 'FAT32' && fs.existsSync(installWimPath)) {
    try {
      const stat = fs.statSync(installWimPath);
      if (stat.size > FAT32_MAX_BYTES) {
        needSplitWim = true;
        sendProgress(
          42,
          `install.wim (${(stat.size / 1024 ** 3).toFixed(2)} GB) excede o limite FAT32 — será dividido automaticamente (install.swm).`,
          'info'
        );
      }
    } catch {}
  }

  const robocopyArgs = [
    sourceRoot,
    targetRoot,
    '/E',
    '/R:2',
    '/W:2',
    '/NDL',
    '/NJH',
    '/NJS',
    '/NC',
    '/NS',
  ];
  if (needSplitWim) {
    robocopyArgs.push('/XF', 'install.wim');
  }

  await new Promise((resolve, reject) => {
    const robocopy = spawn(getRobocopyExe(), robocopyArgs, { windowsHide: true });
    burnProcess = robocopy;
    let copiedFiles = 0;

    robocopy.stdout.on('data', (data) => {
      const lines = data.toString().split(/\r?\n/);
      for (const line of lines) {
        const trimmed = line.trim();
        if (trimmed && !trimmed.startsWith('-')) {
          copiedFiles++;
          const maxCopyPct = needSplitWim ? 72 : 86;
          const pct = Math.min(42 + Math.floor((copiedFiles / 450) * (maxCopyPct - 42)), maxCopyPct);
          sendProgress(pct, `A copiar: ${trimmed.substring(0, 65)}`, 'info');
        }
      }
    });

    robocopy.on('error', (err) => {
      burnProcess = null;
      reject(new Error(`Robocopy falhou ao iniciar: ${err.message}`));
    });

    robocopy.on('close', (code) => {
      burnProcess = null;
      if (cancelRequested) return reject(new Error('Cancelado'));
      if (code <= 7) resolve();
      else reject(new Error(`Robocopy falhou com código ${code}`));
    });
  });

  if (needSplitWim && !cancelRequested) {
    const targetSourcesDir = path.join(targetRoot, 'sources');
    fs.mkdirSync(targetSourcesDir, { recursive: true });
    const targetSwm = path.join(targetSourcesDir, 'install.swm');

    sendProgress(74, 'A dividir install.wim para FAT32 via DISM...', 'info');

    await new Promise((resolve, reject) => {
      const dism = spawn(
        getDismExe(),
        [
          '/Split-Image',
          `/ImageFile:${installWimPath}`,
          `/SWMFile:${targetSwm}`,
          '/FileSize:3800',
        ],
        { windowsHide: true }
      );
      burnProcess = dism;

      dism.stdout.on('data', (data) => {
        const match = data.toString().match(/(\d+(?:\.\d+)?)%/);
        if (match) {
          const pct = 74 + Math.floor((parseFloat(match[1]) / 100) * 12);
          sendProgress(pct, `A dividir install.wim: ${match[1]}%`, 'info');
        }
      });

      dism.on('error', (err) => {
        burnProcess = null;
        reject(new Error(`DISM falhou ao iniciar: ${err.message}`));
      });

      dism.on('close', (code) => {
        burnProcess = null;
        if (cancelRequested) return reject(new Error('Cancelado'));
        if (code === 0) resolve();
        else reject(new Error(`DISM Split-Image falhou com código ${code}`));
      });
    });

    sendProgress(86, 'install.wim dividido com sucesso (install.swm).', 'success');
  }
}

// Desmontar ISO
async function dismountISO(isoPath) {
  try {
    const escapedIso = isoPath.replace(/'/g, "''");
    await runPowerShell(`Dismount-DiskImage -ImagePath '${escapedIso}' -ErrorAction SilentlyContinue`, 15000);
  } catch {}
}

// Aplicar sector de boot (para compatibilidade BIOS)
async function applyBootSector(driveLetter) {
  const bootsectPaths = [
    `${driveLetter}:\\boot\\bootsect.exe`,
    path.join(getSystemRoot(), 'System32', 'bootsect.exe'),
  ];
  const bootsect = bootsectPaths.find((p) => fs.existsSync(p));
  if (!bootsect) return;

  await execFileAsync(bootsect, ['/nt60', `${driveLetter}:`, '/mbr'], { timeout: 30000 });
}

// Encontrar executável 7-Zip
function findSevenZip() {
  const sevenZipPaths = [
    'C:\\Program Files\\7-Zip\\7z.exe',
    'C:\\Program Files (x86)\\7-Zip\\7z.exe',
    path.join(process.resourcesPath || __dirname, '7z.exe'),
  ];
  return sevenZipPaths.find((p) => fs.existsSync(p)) || null;
}

// Extração direta via 7-Zip (fallback)
async function extractISODirect(isoPath, driveLetter, fileSystem) {
  sendProgress(38, 'Modo Fallback: A extrair ISO com 7-Zip...', 'warn');

  const sevenZip = findSevenZip();
  if (!sevenZip) {
    sendProgress(
      0,
      'Erro: Não foi possível montar a ISO e o 7-Zip não está instalado (https://www.7-zip.org/).',
      'error',
      true
    );
    return false;
  }

  const tmpDir = path.join(os.tmpdir(), `rotinaboot_iso_${Date.now()}`);
  fs.mkdirSync(tmpDir, { recursive: true });

  try {
    await new Promise((resolve, reject) => {
      burnProcess = spawn(sevenZip, ['x', isoPath, `-o${tmpDir}`, '-y'], { windowsHide: true });

      burnProcess.stdout.on('data', (data) => {
        const match = data.toString().match(/(\d+)%/);
        if (match) {
          const pct = 38 + Math.floor(parseInt(match[1], 10) * 0.2);
          sendProgress(pct, `A extrair ISO: ${match[1]}%`, 'info');
        }
      });

      burnProcess.on('close', (code) => {
        burnProcess = null;
        if (cancelRequested) return reject(new Error('Cancelado'));
        if (code === 0) resolve();
        else reject(new Error(`7-Zip falhou com código ${code}`));
      });
    });

    await copySourceToUsb(tmpDir, `${driveLetter}:\\`, fileSystem);
    return true;
  } finally {
    try {
      fs.rmSync(tmpDir, { recursive: true, force: true });
    } catch {}
  }
}

// ─── Personalização Windows ("Experiência do Utilizador Windows") ─────────────
function xmlEscape(str) {
  return String(str || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&apos;');
}

async function getHostRegionalSettings() {
  const script = `
$ErrorActionPreference = 'SilentlyContinue'
$culture = (Get-Culture).Name
$sysLocale = (Get-WinSystemLocale).Name
$uiLang = (Get-WinUILanguageOverride).Name
if (-not $uiLang) { $uiLang = $culture }
$langList = Get-WinUserLanguageList
$inputLocale = $null
if ($langList -and $langList.Count -gt 0 -and $langList[0].InputMethodTips.Count -gt 0) {
  $inputLocale = $langList[0].InputMethodTips[0]
}
if (-not $inputLocale) { $inputLocale = $culture }
$tz = (Get-TimeZone).Id
[PSCustomObject]@{
  UILanguage   = if ($uiLang) { $uiLang } else { 'pt-PT' }
  SystemLocale = if ($sysLocale) { $sysLocale } else { $culture }
  UserLocale   = if ($culture) { $culture } else { 'pt-PT' }
  InputLocale  = $inputLocale
  TimeZone     = $tz
} | ConvertTo-Json -Compress
`;
  try {
    const out = await runPowerShell(script, 15000);
    const jsonStart = out.indexOf('{');
    if (jsonStart !== -1) {
      return JSON.parse(out.slice(jsonStart));
    }
  } catch {}
  return {
    UILanguage: 'pt-PT',
    SystemLocale: 'pt-PT',
    UserLocale: 'pt-PT',
    InputLocale: '0816:00000816',
    TimeZone: '',
  };
}

function isWindowsInstallationMedia(usbRoot) {
  return (
    fs.existsSync(path.join(usbRoot, 'sources', 'install.wim')) ||
    fs.existsSync(path.join(usbRoot, 'sources', 'install.esd')) ||
    fs.existsSync(path.join(usbRoot, 'sources', 'install.swm')) ||
    fs.existsSync(path.join(usbRoot, 'sources', 'boot.wim'))
  );
}

function detectTargetArch(usbRoot) {
  if (fs.existsSync(path.join(usbRoot, 'efi', 'boot', 'bootaa64.efi'))) {
    return 'arm64';
  }
  return 'amd64';
}

function buildAutounattendXml(opts, regional, arch, hasStagedSkuPolicy) {
  const {
    bypassHardware,
    bypassNRO,
    createLocalAccount,
    localUsername,
    copyRegionalSettings,
    disableDataCollection,
    disableBitLocker,
    qolImprovements,
  } = opts;

  const cleanUser = String(localUsername || '').trim();
  const useLocalAccount = Boolean(createLocalAccount && cleanUser);
  const passes = [];

  // ── 1. windowsPE pass ─────────────────────────────────────────────────────
  const winPeComponents = [];

  if (copyRegionalSettings && regional) {
    winPeComponents.push(`    <component name="Microsoft-Windows-International-Core-WinPE" processorArchitecture="${arch}" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS">
      <SetupUILanguage>
        <UILanguage>${xmlEscape(regional.UILanguage)}</UILanguage>
      </SetupUILanguage>
      <InputLocale>${xmlEscape(regional.InputLocale)}</InputLocale>
      <SystemLocale>${xmlEscape(regional.SystemLocale)}</SystemLocale>
      <UILanguage>${xmlEscape(regional.UILanguage)}</UILanguage>
      <UserLocale>${xmlEscape(regional.UserLocale)}</UserLocale>
    </component>`);
  }

  if (bypassHardware) {
    const labCommands = [
      ['BypassTPMCheck', 'reg add HKLM\\SYSTEM\\Setup\\LabConfig /v BypassTPMCheck /t REG_DWORD /d 1 /f'],
      ['BypassSecureBootCheck', 'reg add HKLM\\SYSTEM\\Setup\\LabConfig /v BypassSecureBootCheck /t REG_DWORD /d 1 /f'],
      ['BypassRAMCheck', 'reg add HKLM\\SYSTEM\\Setup\\LabConfig /v BypassRAMCheck /t REG_DWORD /d 1 /f'],
      ['BypassStorageCheck', 'reg add HKLM\\SYSTEM\\Setup\\LabConfig /v BypassStorageCheck /t REG_DWORD /d 1 /f'],
      ['BypassCPUCheck', 'reg add HKLM\\SYSTEM\\Setup\\LabConfig /v BypassCPUCheck /t REG_DWORD /d 1 /f'],
    ];
    const items = labCommands
      .map(
        ([desc, cmd], i) => `        <RunSynchronousCommand wcm:action="add">
          <Order>${i + 1}</Order>
          <Path>${xmlEscape(cmd)}</Path>
          <Description>${xmlEscape(desc)}</Description>
        </RunSynchronousCommand>`
      )
      .join('\n');

    winPeComponents.push(`    <component name="Microsoft-Windows-Setup" processorArchitecture="${arch}" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS">
      <RunSynchronous>
${items}
      </RunSynchronous>
    </component>`);
  }

  if (winPeComponents.length > 0) {
    passes.push(`  <settings pass="windowsPE">\n${winPeComponents.join('\n')}\n  </settings>`);
  }

  // ── 2. specialize pass ────────────────────────────────────────────────────
  const specCommands = [];

  if (bypassNRO || useLocalAccount) {
    specCommands.push([
      'Bypass Microsoft Account Requirement (BypassNRO)',
      'reg add HKLM\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\OOBE /v BypassNRO /t REG_DWORD /d 1 /f',
    ]);
  }

  if (disableBitLocker) {
    specCommands.push([
      'Disable Automatic BitLocker Device Encryption',
      'reg add HKLM\\SYSTEM\\CurrentControlSet\\Control\\BitLocker /v PreventDeviceEncryption /t REG_DWORD /d 1 /f',
    ]);
  }

  if (disableDataCollection) {
    specCommands.push([
      'Disable Telemetry Data Collection',
      'reg add HKLM\\SOFTWARE\\Policies\\Microsoft\\Windows\\DataCollection /v AllowTelemetry /t REG_DWORD /d 0 /f',
    ]);
  }

  if (qolImprovements) {
    specCommands.push(
      [
        'QoL: Disable Windows Copilot Policy',
        'reg add HKLM\\SOFTWARE\\Policies\\Microsoft\\Windows\\WindowsCopilot /v TurnOffWindowsCopilot /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Disable OneDrive Forced Sync',
        'reg add HKLM\\SOFTWARE\\Policies\\Microsoft\\Windows\\OneDrive /v DisableFileSyncNGSC /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Prevent New Outlook Auto-Install',
        'reg add HKLM\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\WindowsUpdate\\Orchestrator\\UScheduler_Oobe\\OutlookUpdate /v workCompleted /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Prevent DevHome Auto-Install',
        'reg add HKLM\\SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\WindowsUpdate\\Orchestrator\\UScheduler_Oobe\\DevHomeUpdate /v workCompleted /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Disable Consumer Features & App Promotions',
        'reg add HKLM\\SOFTWARE\\Policies\\Microsoft\\Windows\\CloudContent /v DisableWindowsConsumerFeatures /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Disable Soft Landing Tips',
        'reg add HKLM\\SOFTWARE\\Policies\\Microsoft\\Windows\\CloudContent /v DisableSoftLanding /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Disable Widgets / News and Interests',
        'reg add HKLM\\SOFTWARE\\Policies\\Microsoft\\Dsh /v AllowNewsAndInterests /t REG_DWORD /d 0 /f',
      ]
    );
  }

  if (hasStagedSkuPolicy) {
    specCommands.push([
      'Apply SkuSiPolicy.p7b (KB5042562)',
      'cmd /c if exist "%SystemRoot%\\Setup\\Scripts\\SkuSiPolicy.p7b" copy /Y "%SystemRoot%\\Setup\\Scripts\\SkuSiPolicy.p7b" "%SystemRoot%\\System32\\CodeIntegrity\\SiPolicy.p7b"',
    ]);
  }

  if (specCommands.length > 0) {
    const items = specCommands
      .map(
        ([desc, cmd], i) => `        <RunSynchronousCommand wcm:action="add">
          <Order>${i + 1}</Order>
          <Path>${xmlEscape(cmd)}</Path>
          <Description>${xmlEscape(desc)}</Description>
        </RunSynchronousCommand>`
      )
      .join('\n');

    passes.push(`  <settings pass="specialize">
    <component name="Microsoft-Windows-Deployment" processorArchitecture="${arch}" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS">
      <RunSynchronous>
${items}
      </RunSynchronous>
    </component>
  </settings>`);
  }

  // ── 3. oobeSystem pass ────────────────────────────────────────────────────
  const oobeComponents = [];

  if (copyRegionalSettings && regional) {
    oobeComponents.push(`    <component name="Microsoft-Windows-International-Core" processorArchitecture="${arch}" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS">
      <InputLocale>${xmlEscape(regional.InputLocale)}</InputLocale>
      <SystemLocale>${xmlEscape(regional.SystemLocale)}</SystemLocale>
      <UILanguage>${xmlEscape(regional.UILanguage)}</UILanguage>
      <UserLocale>${xmlEscape(regional.UserLocale)}</UserLocale>
    </component>`);
  }

  const shellParts = [];

  if (copyRegionalSettings && regional && regional.TimeZone) {
    shellParts.push(`      <TimeZone>${xmlEscape(regional.TimeZone)}</TimeZone>`);
  }

  const oobeFlags = [];
  if (bypassNRO || useLocalAccount) {
    oobeFlags.push('        <HideOnlineAccountScreens>true</HideOnlineAccountScreens>');
  }
  if (disableDataCollection) {
    oobeFlags.push('        <ProtectYourPC>3</ProtectYourPC>');
  }
  if (oobeFlags.length > 0) {
    shellParts.push(`      <OOBE>\n${oobeFlags.join('\n')}\n      </OOBE>`);
  }

  if (useLocalAccount) {
    shellParts.push(`      <UserAccounts>
        <LocalAccounts>
          <LocalAccount wcm:action="add">
            <Name>${xmlEscape(cleanUser)}</Name>
            <DisplayName>${xmlEscape(cleanUser)}</DisplayName>
            <Group>Administrators</Group>
            <Password>
              <Value></Value>
              <PlainText>true</PlainText>
            </Password>
          </LocalAccount>
        </LocalAccounts>
      </UserAccounts>`);
  }

  const firstLogon = [];
  if (useLocalAccount) {
    firstLogon.push([
      'Disable Password Expiration for Local Account',
      'net accounts /maxpwage:unlimited',
    ]);
  }
  if (qolImprovements) {
    firstLogon.push(
      [
        'QoL: Disable Copilot for Current User',
        'reg add HKCU\\Software\\Policies\\Microsoft\\Windows\\WindowsCopilot /v TurnOffWindowsCopilot /t REG_DWORD /d 1 /f',
      ],
      [
        'QoL: Disable Welcome / SCOOBE Nags',
        'reg add HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\UserProfileEngagement /v ScoobeSystemSettingEnabled /t REG_DWORD /d 0 /f',
      ],
      [
        'QoL: Disable Start & Suggested Content Ads',
        'reg add HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\ContentDeliveryManager /v SubscribedContent-338388Enabled /t REG_DWORD /d 0 /f',
      ],
      [
        'QoL: Disable Tips & Suggestions',
        'reg add HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\ContentDeliveryManager /v SubscribedContent-338389Enabled /t REG_DWORD /d 0 /f',
      ],
      [
        'QoL: Disable Suggested Apps in Start',
        'reg add HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\ContentDeliveryManager /v SystemPaneSuggestionsEnabled /t REG_DWORD /d 0 /f',
      ],
      [
        'QoL: Remove OneDrive First-Run Setup',
        'reg delete HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\Run /v OneDriveSetup /f',
      ]
    );
  }

  if (firstLogon.length > 0) {
    const flItems = firstLogon
      .map(
        ([desc, cmd], i) => `        <SynchronousCommand wcm:action="add">
          <Order>${i + 1}</Order>
          <CommandLine>${xmlEscape(cmd)}</CommandLine>
          <Description>${xmlEscape(desc)}</Description>
        </SynchronousCommand>`
      )
      .join('\n');
    shellParts.push(`      <FirstLogonCommands>\n${flItems}\n      </FirstLogonCommands>`);
  }

  if (shellParts.length > 0) {
    oobeComponents.push(`    <component name="Microsoft-Windows-Shell-Setup" processorArchitecture="${arch}" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS">
${shellParts.join('\n')}
    </component>`);
  }

  if (oobeComponents.length > 0) {
    passes.push(`  <settings pass="oobeSystem">\n${oobeComponents.join('\n')}\n  </settings>`);
  }

  if (passes.length === 0) return null;

  return `<?xml version="1.0" encoding="utf-8"?>
<unattend xmlns="urn:schemas-microsoft-com:unattend"
          xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State"
          xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
${passes.join('\n')}
</unattend>
`;
}

// Extrair ficheiro específico de sources\boot.wim usando 7-Zip ou DISM (somente leitura)
async function extractFileFromBootWim(bootWimPath, internalRelPaths, destFile) {
  if (!fs.existsSync(bootWimPath)) return false;

  const sevenZip = findSevenZip();
  if (sevenZip) {
    const tmpDir = path.join(os.tmpdir(), `rotinaboot_wim_${Date.now()}`);
    fs.mkdirSync(tmpDir, { recursive: true });
    try {
      for (const rel of internalRelPaths) {
        try {
          await execFileAsync(sevenZip, ['e', bootWimPath, `-o${tmpDir}`, rel, '-y'], {
            timeout: 45000,
          });
          const base = path.basename(rel);
          const candidate = path.join(tmpDir, base);
          if (fs.existsSync(candidate)) {
            fs.mkdirSync(path.dirname(destFile), { recursive: true });
            fs.copyFileSync(candidate, destFile);
            return true;
          }
        } catch {}
      }
    } finally {
      try {
        fs.rmSync(tmpDir, { recursive: true, force: true });
      } catch {}
    }
  }

  // Fallback via DISM Mount-Wim (ReadOnly)
  const mountDir = path.join(os.tmpdir(), `rotinaboot_mount_${Date.now()}`);
  fs.mkdirSync(mountDir, { recursive: true });
  let mounted = false;
  try {
    await execFileAsync(
      getDismExe(),
      ['/Mount-Wim', `/WimFile:${bootWimPath}`, '/index:1', `/MountDir:${mountDir}`, '/ReadOnly'],
      { timeout: 120000 }
    );
    mounted = true;
    for (const rel of internalRelPaths) {
      const normalized = rel.replace(/^1[\\/]/, '');
      const candidate = path.join(mountDir, normalized);
      if (fs.existsSync(candidate)) {
        fs.mkdirSync(path.dirname(destFile), { recursive: true });
        fs.copyFileSync(candidate, destFile);
        return true;
      }
    }
  } catch {
    return false;
  } finally {
    if (mounted) {
      try {
        await execFileAsync(getDismExe(), ['/Unmount-Wim', `/MountDir:${mountDir}`, '/discard'], {
          timeout: 60000,
        });
      } catch {}
    }
    try {
      fs.rmSync(mountDir, { recursive: true, force: true });
    } catch {}
  }

  return false;
}

async function applyUefiCa2023Bootloaders(usbRoot, arch) {
  sendProgress(91, "A aplicar carregadores de arranque 'Windows UEFI CA 2023'...", 'info');

  const bootEfiName = arch === 'arm64' ? 'bootaa64.efi' : 'bootx64.efi';
  const efiBootTarget = path.join(usbRoot, 'efi', 'boot', bootEfiName);
  const efiMsBootTarget = path.join(usbRoot, 'efi', 'microsoft', 'boot', 'bootmgfw.efi');

  // 1. Verificar ficheiros *_EX.efi já existentes na USB
  const directCandidates = [
    path.join(usbRoot, 'efi', 'microsoft', 'boot', 'bootmgfw_EX.efi'),
    path.join(usbRoot, 'efi', 'microsoft', 'boot', 'bootmgfw_ex.efi'),
    path.join(usbRoot, 'efi', 'boot', arch === 'arm64' ? 'bootaa64_EX.efi' : 'bootx64_EX.efi'),
    path.join(usbRoot, 'boot', 'efi_ex', 'bootmgfw_EX.efi'),
  ];

  const foundDirect = directCandidates.find((p) => fs.existsSync(p));
  if (foundDirect) {
    fs.mkdirSync(path.dirname(efiBootTarget), { recursive: true });
    fs.mkdirSync(path.dirname(efiMsBootTarget), { recursive: true });
    fs.copyFileSync(foundDirect, efiBootTarget);
    fs.copyFileSync(foundDirect, efiMsBootTarget);
    sendProgress(92, 'Carregadores UEFI CA 2023 aplicados a partir da imagem.', 'success');
    return;
  }

  // 2. Tentar extrair bootmgfw_EX.efi de sources\boot.wim
  const bootWim = path.join(usbRoot, 'sources', 'boot.wim');
  const tmpEfi = path.join(os.tmpdir(), `rotinaboot_ca2023_${Date.now()}.efi`);
  try {
    const ok = await extractFileFromBootWim(
      bootWim,
      [
        'Windows\\Boot\\EFI_EX\\bootmgfw_EX.efi',
        '1\\Windows\\Boot\\EFI_EX\\bootmgfw_EX.efi',
      ],
      tmpEfi
    );
    if (ok && fs.existsSync(tmpEfi)) {
      fs.mkdirSync(path.dirname(efiBootTarget), { recursive: true });
      fs.mkdirSync(path.dirname(efiMsBootTarget), { recursive: true });
      fs.copyFileSync(tmpEfi, efiBootTarget);
      fs.copyFileSync(tmpEfi, efiMsBootTarget);
      sendProgress(92, 'Carregadores UEFI CA 2023 extraídos de boot.wim e aplicados.', 'success');
      return;
    }
  } finally {
    try {
      if (fs.existsSync(tmpEfi)) fs.unlinkSync(tmpEfi);
    } catch {}
  }

  sendProgress(
    92,
    'Aviso: Esta ISO não contém carregadores Windows UEFI CA 2023 (bootmgfw_EX.efi); mantidos os originais.',
    'warn'
  );
}

async function applySkuSiPolicyFile(usbRoot) {
  sendProgress(93, 'A aplicar ficheiro SkuSiPolicy.p7b (KB5042562)...', 'info');

  const efiDest = path.join(usbRoot, 'efi', 'microsoft', 'boot', 'SkuSiPolicy.p7b');
  const oemDest = path.join(
    usbRoot,
    'sources',
    '$OEM$',
    '$$',
    'Setup',
    'Scripts',
    'SkuSiPolicy.p7b'
  );

  // 1. Procurar na própria USB ou no sistema anfitrião
  const candidates = [
    path.join(usbRoot, 'efi', 'microsoft', 'boot', 'SkuSiPolicy.p7b'),
    path.join(usbRoot, 'sources', 'SkuSiPolicy.p7b'),
    path.join(getSystemRoot(), 'System32', 'SecureBootUpdates', 'SkuSiPolicy.p7b'),
  ];

  let sourcePolicy = candidates.find((p) => fs.existsSync(p)) || null;
  let tempPolicy = null;

  // 2. Se não encontrado, tentar extrair de sources\boot.wim
  if (!sourcePolicy) {
    tempPolicy = path.join(os.tmpdir(), `rotinaboot_skusipolicy_${Date.now()}.p7b`);
    const ok = await extractFileFromBootWim(
      path.join(usbRoot, 'sources', 'boot.wim'),
      [
        'Windows\\System32\\SecureBootUpdates\\SkuSiPolicy.p7b',
        '1\\Windows\\System32\\SecureBootUpdates\\SkuSiPolicy.p7b',
      ],
      tempPolicy
    );
    if (ok && fs.existsSync(tempPolicy)) {
      sourcePolicy = tempPolicy;
    }
  }

  try {
    if (sourcePolicy && fs.existsSync(sourcePolicy)) {
      fs.mkdirSync(path.dirname(efiDest), { recursive: true });
      fs.mkdirSync(path.dirname(oemDest), { recursive: true });
      if (path.resolve(sourcePolicy) !== path.resolve(efiDest)) {
        fs.copyFileSync(sourcePolicy, efiDest);
      }
      fs.copyFileSync(sourcePolicy, oemDest);
      sendProgress(94, 'SkuSiPolicy.p7b aplicado em EFI e na pasta de instalação.', 'success');
      return true;
    }
  } finally {
    if (tempPolicy) {
      try {
        if (fs.existsSync(tempPolicy)) fs.unlinkSync(tempPolicy);
      } catch {}
    }
  }

  sendProgress(
    94,
    'Aviso: Ficheiro SkuSiPolicy.p7b não encontrado na ISO nem neste computador.',
    'warn'
  );
  return false;
}

async function applyWindowsCustomizations(driveLetter, windowsOptions) {
  if (!windowsOptions || typeof windowsOptions !== 'object') return;

  const anySelected = Boolean(
    windowsOptions.bypassWin11Onboarding ||
      windowsOptions.bypassHardware ||
      windowsOptions.bypassNRO ||
      (windowsOptions.createLocalAccount && String(windowsOptions.localUsername || '').trim()) ||
      windowsOptions.copyRegionalSettings ||
      windowsOptions.disableDataCollection ||
      windowsOptions.disableBitLocker ||
      windowsOptions.qolImprovements ||
      windowsOptions.useUefiCa2023 ||
      windowsOptions.applySkuSiPolicy
  );

  if (!anySelected) return;

  const usbRoot = `${driveLetter}:\\`;
  if (!isWindowsInstallationMedia(usbRoot)) {
    sendProgress(
      88,
      'ISO não aparenta ser uma imagem de instalação Windows — personalizações Windows ignoradas.',
      'info'
    );
    return;
  }

  sendProgress(88, 'A aplicar opções de Experiência do Utilizador Windows...', 'info');
  const arch = detectTargetArch(usbRoot);

  let hasStagedSkuPolicy = false;
  if (windowsOptions.applySkuSiPolicy) {
    hasStagedSkuPolicy = await applySkuSiPolicyFile(usbRoot);
  }

  if (windowsOptions.useUefiCa2023) {
    await applyUefiCa2023Bootloaders(usbRoot, arch);
  }

  if (windowsOptions.bypassWin11Onboarding) {
    const templatePath = path.join(__dirname, 'templates', 'autounattend-win11-onboarding.xml');
    if (!fs.existsSync(templatePath)) {
      throw new Error(`Modelo autounattend.xml não encontrado em: ${templatePath}`);
    }
    const unattendPath = path.join(usbRoot, 'autounattend.xml');
    const rawTemplate = fs.readFileSync(templatePath);
    fs.writeFileSync(unattendPath, rawTemplate);
    sendProgress(
      95,
      `Ficheiro autounattend.xml (Bypass Windows 11 onboarding) copiado para ${unattendPath}`,
      'success'
    );
    return;
  }

  let regional = null;
  if (windowsOptions.copyRegionalSettings) {
    sendProgress(89, 'A recolher definições regionais deste computador...', 'info');
    regional = await getHostRegionalSettings();
    sendProgress(
      90,
      `Opções regionais: ${regional.UserLocale} | Teclado: ${regional.InputLocale}${regional.TimeZone ? ` | Fuso: ${regional.TimeZone}` : ''}`,
      'info'
    );
  }

  const xml = buildAutounattendXml(windowsOptions, regional, arch, hasStagedSkuPolicy);
  if (xml) {
    const unattendPath = path.join(usbRoot, 'autounattend.xml');
    fs.writeFileSync(unattendPath, xml, 'utf8');
    sendProgress(95, `Ficheiro autounattend.xml gerado em ${unattendPath}`, 'success');
  }
}

// ─── Linux/macOS: parted + rsync ──────────────────────────────────────────────
async function burnUnix({ isoPath, drivePath, partitionScheme, fileSystem, volumeLabel }) {
  const isRoot = process.getuid && process.getuid() === 0;
  if (!isRoot) {
    sendProgress(
      0,
      'Erro: Necessita de permissões de root (sudo) para escrever na drive.',
      'error',
      true
    );
    return;
  }

  sendProgress(10, `A limpar e reparticionar ${drivePath}...`, 'info');
  await execFileAsync('parted', [
    drivePath,
    '--script',
    'mklabel',
    partitionScheme === 'GPT' ? 'gpt' : 'msdos',
  ]);
  await execFileAsync('parted', [
    drivePath,
    '--script',
    'mkpart',
    'primary',
    fileSystem.toLowerCase(),
    '1MiB',
    '100%',
  ]);

  sendProgress(25, 'A formatar partição...', 'info');
  const partition = `${drivePath}1`;
  const label = (volumeLabel || 'BOOTUSB').substring(0, 11);

  if (fileSystem === 'FAT32') {
    await execFileAsync('mkfs.vfat', ['-F', '32', '-n', label, partition]);
  } else if (fileSystem === 'NTFS') {
    await execFileAsync('mkfs.ntfs', ['-f', '-L', label, partition]);
  } else {
    await execFileAsync('mkfs.exfat', ['-n', label, partition]);
  }

  sendProgress(40, 'Partição formatada. A montar ISO e copiar conteúdo...', 'success');

  const mountISO = `/mnt/rotinaboot_iso_${Date.now()}`;
  const mountUSB = `/mnt/rotinaboot_usb_${Date.now()}`;
  fs.mkdirSync(mountISO, { recursive: true });
  fs.mkdirSync(mountUSB, { recursive: true });

  try {
    await execFileAsync('mount', ['-o', 'loop', isoPath, mountISO]);
    await execFileAsync('mount', [partition, mountUSB]);

    sendProgress(50, 'A copiar ficheiros da ISO...', 'info');

    await new Promise((resolve, reject) => {
      burnProcess = spawn('rsync', ['-a', '--info=progress2', `${mountISO}/`, `${mountUSB}/`]);

      burnProcess.stdout.on('data', (data) => {
        const match = data.toString().match(/(\d+)%/);
        if (match) {
          const pct = 50 + Math.floor(parseInt(match[1], 10) * 0.45);
          sendProgress(pct, `A copiar: ${match[1]}%`, 'info');
        }
      });

      burnProcess.on('close', (code) => {
        burnProcess = null;
        if (cancelRequested) return reject(new Error('Cancelado'));
        if (code === 0) resolve();
        else reject(new Error(`rsync falhou com código ${code}`));
      });
    });

    sendProgress(97, 'A sincronizar disco...', 'info');
    await execFileAsync('sync', []);
  } finally {
    try {
      await execFileAsync('umount', [mountISO]);
    } catch {}
    try {
      await execFileAsync('umount', [mountUSB]);
    } catch {}
    try {
      fs.rmdirSync(mountISO);
      fs.rmdirSync(mountUSB);
    } catch {}
  }

  sendProgress(100, 'Pen USB bootável criada com sucesso!', 'success', true);
}

// ─── Utils ────────────────────────────────────────────────────────────────────
function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}
