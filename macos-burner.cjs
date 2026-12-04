'use strict';

const fs = require('fs');
const path = require('path');
const os = require('os');
const zlib = require('zlib');
const crypto = require('crypto');
const { spawn, execFile } = require('child_process');

const SECTOR_SIZE = 512;
const WRITE_ALIGN = 4096;
const CHUNK_BUFFER_SIZE = 1024 * 1024; // 1 MiB (alinhado a 512 e 4096 bytes)

const BLKX_TYPE = {
  ZERO_FILL: 0x00000000,
  RAW: 0x00000001,
  IGNORE: 0x00000002,
  ADC: 0x80000004,
  ZLIB: 0x80000005,
  BZ2: 0x80000006,
  LZFSE: 0x80000007,
  LZMA: 0x80000008,
  COMMENT: 0x7ffffffe,
  LAST: 0xffffffff,
};

function readUInt64BEAsNumber(buf, offset) {
  return Number(buf.readBigUInt64BE(offset));
}

function findDmg2Img() {
  const candidates = [
    path.join(process.resourcesPath || __dirname, 'dmg2img.exe'),
    path.join(__dirname, 'dmg2img.exe'),
    'C:\\Program Files\\dmg2img\\dmg2img.exe',
    'C:\\Program Files (x86)\\dmg2img\\dmg2img.exe',
  ];
  return candidates.find((p) => fs.existsSync(p)) || null;
}

/**
 * Inspeciona um ficheiro .dmg / .iso / .img / .cdr / .raw de macOS.
 * Deteta trailer UDIF ('koly'), tabelas 'mish', codecs de compressão e tamanho final.
 */
function inspectMacosImage(imagePath) {
  const stat = fs.statSync(imagePath);
  const fileSize = stat.size;
  const ext = path.extname(imagePath).toLowerCase();

  const info = {
    path: imagePath,
    fileName: path.basename(imagePath),
    ext,
    fileSize,
    format: 'raw', // 'udif-dmg' | 'iso9660' | 'raw-gpt' | 'raw-apm' | 'raw'
    formatLabel: 'Imagem Raw / Disco macOS',
    uncompressedSize: fileSize,
    nativeZlibStreamSupported: false,
    codecs: [],
    partitions: 0,
    koly: null,
    mishBlocks: [],
  };

  if (fileSize < 512) return info;

  const fd = fs.openSync(imagePath, 'r');
  try {
    // 1. Verificar trailer UDIF 'koly' nos últimos 512 bytes
    const tail = Buffer.alloc(512);
    fs.readSync(fd, tail, 0, 512, fileSize - 512);

    if (tail.toString('ascii', 0, 4) === 'koly') {
      const dataForkOffset = readUInt64BEAsNumber(tail, 24);
      const dataForkLength = readUInt64BEAsNumber(tail, 32);
      const xmlOffset = readUInt64BEAsNumber(tail, 216);
      const xmlLength = readUInt64BEAsNumber(tail, 224);
      const sectorCount = readUInt64BEAsNumber(tail, 492);

      info.format = 'udif-dmg';
      info.formatLabel = 'Apple UDIF (.dmg)';
      info.koly = { dataForkOffset, dataForkLength, xmlOffset, xmlLength, sectorCount };
      if (sectorCount > 0) {
        info.uncompressedSize = sectorCount * SECTOR_SIZE;
      }

      if (xmlLength > 0 && xmlLength < 64 * 1024 * 1024 && xmlOffset + xmlLength <= fileSize) {
        const xmlBuf = Buffer.alloc(xmlLength);
        fs.readSync(fd, xmlBuf, 0, xmlLength, xmlOffset);
        const xmlStr = xmlBuf.toString('utf8');

        const parsed = parseBlkxFromPlist(xmlStr);
        info.mishBlocks = parsed.mishBlocks;
        info.partitions = parsed.mishBlocks.length;
        info.codecs = parsed.codecs;

        if (parsed.maxEndSector > 0) {
          info.uncompressedSize = Math.max(info.uncompressedSize, parsed.maxEndSector * SECTOR_SIZE);
        }

        const unsupported = parsed.codecs.filter((c) => !['zero', 'raw', 'zlib'].includes(c));
        info.nativeZlibStreamSupported = parsed.mishBlocks.length > 0 && unsupported.length === 0;

        if (unsupported.length > 0) {
          info.formatLabel = `Apple UDIF (.dmg — ${unsupported.join(', ').toUpperCase()})`;
        } else if (parsed.codecs.includes('zlib')) {
          info.formatLabel = 'Apple UDIF (.dmg comprimido zlib)';
        } else {
          info.formatLabel = 'Apple UDIF (.dmg sem compressão)';
        }
      }
      return info;
    }

    // 2. Verificar assinaturas de imagem raw (GPT / APM / ISO 9660)
    const head = Buffer.alloc(Math.min(fileSize, 36864));
    fs.readSync(fd, head, 0, head.length, 0);

    const hasGpt = head.length >= 520 && head.toString('ascii', 512, 520) === 'EFI PART';
    const hasIso9660 = head.length >= 32774 && head.toString('ascii', 32769, 32774) === 'CD001';
    const hasApm = head.length >= 514 && head.toString('ascii', 512, 514) === 'PM';

    if (hasGpt && hasIso9660) {
      info.format = 'raw-gpt';
      info.formatLabel = 'ISO Híbrida macOS (GPT + ISO 9660)';
    } else if (hasGpt) {
      info.format = 'raw-gpt';
      info.formatLabel = 'Imagem de Disco macOS (GPT / HFS+ / APFS)';
    } else if (hasApm) {
      info.format = 'raw-apm';
      info.formatLabel = 'Imagem Apple Partition Map (APM)';
    } else if (hasIso9660) {
      info.format = 'iso9660';
      info.formatLabel = 'Imagem ISO 9660 / UDF (macOS)';
    } else if (ext === '.dmg') {
      info.format = 'raw';
      info.formatLabel = 'Imagem .DMG Raw (UDRW/UDTO)';
    }
  } finally {
    fs.closeSync(fd);
  }

  return info;
}

function parseBlkxFromPlist(xmlStr) {
  const mishBlocks = [];
  const codecSet = new Set();
  let maxEndSector = 0;

  // Isolar secção <key>blkx</key> ... <array>...</array>
  const blkxMatch = xmlStr.match(/<key>\s*blkx\s*<\/key>\s*<array>([\s\S]*?)<\/array>/i);
  const scope = blkxMatch ? blkxMatch[1] : xmlStr;

  const dataRegex = /<data>([\s\S]*?)<\/data>/gi;
  let match;
  while ((match = dataRegex.exec(scope)) !== null) {
    const b64 = match[1].replace(/\s+/g, '');
    if (!b64) continue;
    const raw = Buffer.from(b64, 'base64');
    if (raw.length < 204 || raw.toString('ascii', 0, 4) !== 'mish') continue;

    const firstSector = readUInt64BEAsNumber(raw, 8);
    const sectorCount = readUInt64BEAsNumber(raw, 16);
    const dataStart = readUInt64BEAsNumber(raw, 24);
    const chunkCount = raw.readUInt32BE(200);

    const chunks = [];
    for (let i = 0; i < chunkCount; i++) {
      const off = 204 + i * 40;
      if (off + 40 > raw.length) break;

      const entryType = raw.readUInt32BE(off);
      const secNum = readUInt64BEAsNumber(raw, off + 8);
      const secCount = readUInt64BEAsNumber(raw, off + 16);
      const compOffset = readUInt64BEAsNumber(raw, off + 24);
      const compLength = readUInt64BEAsNumber(raw, off + 32);

      if (entryType === BLKX_TYPE.LAST) break;
      if (entryType === BLKX_TYPE.COMMENT) continue;

      if (entryType === BLKX_TYPE.ZERO_FILL || entryType === BLKX_TYPE.IGNORE) {
        codecSet.add('zero');
      } else if (entryType === BLKX_TYPE.RAW) {
        codecSet.add('raw');
      } else if (entryType === BLKX_TYPE.ZLIB) {
        codecSet.add('zlib');
      } else if (entryType === BLKX_TYPE.ADC) {
        codecSet.add('adc');
      } else if (entryType === BLKX_TYPE.BZ2) {
        codecSet.add('bzip2');
      } else if (entryType === BLKX_TYPE.LZFSE) {
        codecSet.add('lzfse');
      } else if (entryType === BLKX_TYPE.LZMA) {
        codecSet.add('lzma');
      } else {
        codecSet.add(`0x${entryType.toString(16)}`);
      }

      const absStartSector = firstSector + secNum;
      const absEndSector = absStartSector + secCount;
      if (absEndSector > maxEndSector) maxEndSector = absEndSector;

      chunks.push({
        entryType,
        absStartSector,
        sectorCount: secCount,
        compOffset,
        compLength,
      });
    }

    mishBlocks.push({
      firstSector,
      sectorCount,
      dataStart,
      chunks,
    });
  }

  return { mishBlocks, codecs: Array.from(codecSet), maxEndSector };
}

/**
 * Escritor sequencial alinhado a blocos de 1 MiB (múltiplo de 4096 bytes)
 * para escrita direta segura em \\.\PhysicalDriveN no Windows.
 */
class AlignedDiskWriter {
  constructor(fd) {
    this.fd = fd;
    this.position = 0; // posição real já escrita no disco
    this.buffer = Buffer.alloc(CHUNK_BUFFER_SIZE);
    this.bufferedLen = 0;
    this.totalBytesWritten = 0;
    this.headHash = crypto.createHash('sha256');
    this.headBytesHashed = 0;
    this.HEAD_VERIFY_LIMIT = 16 * 1024 * 1024; // 16 MiB para verificação rápida
  }

  _updateHash(buf, offset, length) {
    if (this.headBytesHashed >= this.HEAD_VERIFY_LIMIT) return;
    const take = Math.min(length, this.HEAD_VERIFY_LIMIT - this.headBytesHashed);
    if (take > 0) {
      this.headHash.update(buf.subarray(offset, offset + take));
      this.headBytesHashed += take;
    }
  }

  write(data) {
    let srcOff = 0;
    while (srcOff < data.length) {
      const space = CHUNK_BUFFER_SIZE - this.bufferedLen;
      const toCopy = Math.min(space, data.length - srcOff);
      data.copy(this.buffer, this.bufferedLen, srcOff, srcOff + toCopy);
      this.bufferedLen += toCopy;
      srcOff += toCopy;

      if (this.bufferedLen === CHUNK_BUFFER_SIZE) {
        this._flushFullBlock();
      }
    }
  }

  writeZeros(byteCount) {
    const zeroChunk = Buffer.alloc(Math.min(byteCount, 256 * 1024));
    let remaining = byteCount;
    while (remaining > 0) {
      const n = Math.min(remaining, zeroChunk.length);
      this.write(n === zeroChunk.length ? zeroChunk : zeroChunk.subarray(0, n));
      remaining -= n;
    }
  }

  getLogicalPosition() {
    return this.position + this.bufferedLen;
  }

  _flushFullBlock() {
    this._updateHash(this.buffer, 0, CHUNK_BUFFER_SIZE);
    const written = fs.writeSync(this.fd, this.buffer, 0, CHUNK_BUFFER_SIZE, this.position);
    if (written !== CHUNK_BUFFER_SIZE) {
      throw new Error(`Escrita incompleta no disco físico (${written}/${CHUNK_BUFFER_SIZE} bytes).`);
    }
    this.position += CHUNK_BUFFER_SIZE;
    this.totalBytesWritten += CHUNK_BUFFER_SIZE;
    this.bufferedLen = 0;
  }

  flushFinal() {
    if (this.bufferedLen === 0) return;
    const alignedLen = Math.ceil(this.bufferedLen / WRITE_ALIGN) * WRITE_ALIGN;
    if (alignedLen > this.bufferedLen) {
      this.buffer.fill(0, this.bufferedLen, alignedLen);
    }
    this._updateHash(this.buffer, 0, alignedLen);
    const written = fs.writeSync(this.fd, this.buffer, 0, alignedLen, this.position);
    if (written !== alignedLen) {
      throw new Error(`Escrita final incompleta no disco físico (${written}/${alignedLen} bytes).`);
    }
    this.position += alignedLen;
    this.totalBytesWritten += alignedLen;
    this.bufferedLen = 0;
  }

  getHeadDigest() {
    return {
      digest: this.headHash.digest('hex'),
      bytesHashed: this.headBytesHashed,
    };
  }
}

/**
 * Verifica os primeiros N bytes gravados no disco físico comparando SHA-256.
 */
function verifyPhysicalDriveHead(devicePath, expectedDigest, bytesToRead, sendProgress, isCancelled) {
  sendProgress(91, 'A verificar integridade dos dados gravados na USB...', 'info');
  const fd = fs.openSync(devicePath, 'r');
  try {
    const hash = crypto.createHash('sha256');
    const buf = Buffer.alloc(CHUNK_BUFFER_SIZE);
    let offset = 0;
    while (offset < bytesToRead) {
      if (isCancelled()) throw new Error('Cancelado');
      const toRead = Math.min(CHUNK_BUFFER_SIZE, bytesToRead - offset);
      const alignedRead = Math.ceil(toRead / WRITE_ALIGN) * WRITE_ALIGN;
      const bytesRead = fs.readSync(fd, buf, 0, alignedRead, offset);
      if (bytesRead <= 0) break;
      hash.update(buf.subarray(0, Math.min(toRead, bytesRead)));
      offset += toRead;
    }
    const actual = hash.digest('hex');
    if (actual !== expectedDigest) {
      throw new Error('Falha na verificação de integridade: os dados lidos diferem dos gravados.');
    }
    sendProgress(95, 'Verificação de integridade (SHA-256) aprovada!', 'success');
  } finally {
    fs.closeSync(fd);
  }
}

/**
 * Grava um ficheiro raw (.iso, .cdr, .img, .raw ou .dmg não comprimido) diretamente para \\.\PhysicalDriveN.
 */
async function streamRawFileToDisk({
  sourcePath,
  devicePath,
  diskSizeBytes,
  verifyWrite,
  sendProgress,
  isCancelled,
}) {
  const totalBytes = fs.statSync(sourcePath).size;
  if (diskSizeBytes > 0 && totalBytes > diskSizeBytes) {
    throw new Error(
      `A imagem (${(totalBytes / 1024 ** 3).toFixed(2)} GB) é maior que a unidade USB (${(diskSizeBytes / 1024 ** 3).toFixed(2)} GB).`
    );
  }

  const srcFd = fs.openSync(sourcePath, 'r');
  let dstFd = null;
  const startTime = Date.now();
  let lastReport = 0;

  try {
    dstFd = fs.openSync(devicePath, 'r+');
    const writer = new AlignedDiskWriter(dstFd);
    const readBuf = Buffer.alloc(CHUNK_BUFFER_SIZE);
    let readOffset = 0;

    while (readOffset < totalBytes) {
      if (isCancelled()) throw new Error('Cancelado');

      const toRead = Math.min(CHUNK_BUFFER_SIZE, totalBytes - readOffset);
      const bytesRead = fs.readSync(srcFd, readBuf, 0, toRead, readOffset);
      if (bytesRead <= 0) break;

      writer.write(bytesRead === readBuf.length ? readBuf : readBuf.subarray(0, bytesRead));
      readOffset += bytesRead;

      const now = Date.now();
      if (now - lastReport >= 350 || readOffset >= totalBytes) {
        lastReport = now;
        const ratio = readOffset / Math.max(1, totalBytes);
        const pct = 20 + Math.floor(ratio * 68);
        const elapsedSec = Math.max(0.1, (now - startTime) / 1000);
        const speedMBs = (readOffset / (1024 * 1024) / elapsedSec).toFixed(1);
        const doneMB = (readOffset / (1024 * 1024)).toFixed(0);
        const totalMB = (totalBytes / (1024 * 1024)).toFixed(0);
        sendProgress(
          pct,
          `A gravar imagem macOS: ${doneMB} / ${totalMB} MB (${speedMBs} MB/s)`,
          'info'
        );
        // Ceder event loop para manter UI e cancelamento responsivos
        await new Promise((r) => setImmediate(r));
      }
    }

    writer.flushFinal();
    try {
      fs.fsyncSync(dstFd);
    } catch {}
    fs.closeSync(dstFd);
    dstFd = null;

    const headInfo = writer.getHeadDigest();
    if (verifyWrite && headInfo.bytesHashed > 0) {
      verifyPhysicalDriveHead(
        devicePath,
        headInfo.digest,
        headInfo.bytesHashed,
        sendProgress,
        isCancelled
      );
    }
  } finally {
    try {
      fs.closeSync(srcFd);
    } catch {}
    if (dstFd !== null) {
      try {
        fs.closeSync(dstFd);
      } catch {}
    }
  }
}

/**
 * Descomprime uma imagem UDIF .dmg (zlib/raw/zero) em fluxo direto para \\.\PhysicalDriveN
 * sem precisar de criar um ficheiro temporário gigante em disco.
 */
async function streamUdifDmgToDisk({
  imageInfo,
  devicePath,
  diskSizeBytes,
  verifyWrite,
  sendProgress,
  isCancelled,
}) {
  const totalOutBytes = imageInfo.uncompressedSize;
  if (diskSizeBytes > 0 && totalOutBytes > diskSizeBytes) {
    throw new Error(
      `A imagem .DMG descomprimida (${(totalOutBytes / 1024 ** 3).toFixed(2)} GB) excede a capacidade da unidade USB (${(diskSizeBytes / 1024 ** 3).toFixed(2)} GB).`
    );
  }

  // Reunir e ordenar todos os chunks por setor de destino
  const allChunks = [];
  for (const mish of imageInfo.mishBlocks) {
    for (const c of mish.chunks) {
      if (c.sectorCount <= 0) continue;
      allChunks.push({
        ...c,
        fileOffset: imageInfo.koly.dataForkOffset + mish.dataStart + c.compOffset,
      });
    }
  }
  allChunks.sort((a, b) => a.absStartSector - b.absStartSector);

  const srcFd = fs.openSync(imageInfo.path, 'r');
  let dstFd = null;
  const startTime = Date.now();
  let lastReport = 0;

  try {
    dstFd = fs.openSync(devicePath, 'r+');
    const writer = new AlignedDiskWriter(dstFd);

    for (const chunk of allChunks) {
      if (isCancelled()) throw new Error('Cancelado');

      const targetByteOffset = chunk.absStartSector * SECTOR_SIZE;
      const chunkOutBytes = chunk.sectorCount * SECTOR_SIZE;
      const currentPos = writer.getLogicalPosition();

      // Preencher eventuais lacunas entre partições com zeros
      if (targetByteOffset > currentPos) {
        writer.writeZeros(targetByteOffset - currentPos);
      } else if (targetByteOffset < currentPos) {
        // Bloco sobreposto já escrito — ignorar com segurança
        continue;
      }

      if (chunk.entryType === BLKX_TYPE.ZERO_FILL || chunk.entryType === BLKX_TYPE.IGNORE) {
        writer.writeZeros(chunkOutBytes);
      } else if (chunk.entryType === BLKX_TYPE.RAW) {
        let remaining = chunk.compLength;
        let fOff = chunk.fileOffset;
        const tmp = Buffer.alloc(Math.min(remaining, CHUNK_BUFFER_SIZE));
        while (remaining > 0) {
          if (isCancelled()) throw new Error('Cancelado');
          const n = Math.min(remaining, tmp.length);
          const got = fs.readSync(srcFd, tmp, 0, n, fOff);
          if (got <= 0) break;
          writer.write(got === tmp.length ? tmp : tmp.subarray(0, got));
          fOff += got;
          remaining -= got;
        }
        const pad = chunkOutBytes - chunk.compLength;
        if (pad > 0) writer.writeZeros(pad);
      } else if (chunk.entryType === BLKX_TYPE.ZLIB) {
        const compBuf = Buffer.alloc(chunk.compLength);
        fs.readSync(srcFd, compBuf, 0, chunk.compLength, chunk.fileOffset);
        const inflated = zlib.inflateSync(compBuf);
        writer.write(inflated);
        const pad = chunkOutBytes - inflated.length;
        if (pad > 0) writer.writeZeros(pad);
      }

      const now = Date.now();
      const writtenNow = writer.getLogicalPosition();
      if (now - lastReport >= 350) {
        lastReport = now;
        const ratio = Math.min(1, writtenNow / Math.max(1, totalOutBytes));
        const pct = 20 + Math.floor(ratio * 68);
        const elapsedSec = Math.max(0.1, (now - startTime) / 1000);
        const speedMBs = (writtenNow / (1024 * 1024) / elapsedSec).toFixed(1);
        const doneMB = (writtenNow / (1024 * 1024)).toFixed(0);
        const totalMB = (totalOutBytes / (1024 * 1024)).toFixed(0);
        sendProgress(
          pct,
          `A descomprimir e gravar .DMG: ${doneMB} / ${totalMB} MB (${speedMBs} MB/s)`,
          'info'
        );
        await new Promise((r) => setImmediate(r));
      }
    }

    writer.flushFinal();
    try {
      fs.fsyncSync(dstFd);
    } catch {}
    fs.closeSync(dstFd);
    dstFd = null;

    const headInfo = writer.getHeadDigest();
    if (verifyWrite && headInfo.bytesHashed > 0) {
      verifyPhysicalDriveHead(
        devicePath,
        headInfo.digest,
        headInfo.bytesHashed,
        sendProgress,
        isCancelled
      );
    }
  } finally {
    try {
      fs.closeSync(srcFd);
    } catch {}
    if (dstFd !== null) {
      try {
        fs.closeSync(dstFd);
      } catch {}
    }
  }
}

/**
 * Converte um .DMG com codecs externos (bzip2/lzfse/lzma) usando dmg2img ou 7-Zip
 * para uma imagem temporária raw antes de gravar no disco físico.
 */
async function convertExoticDmgToRaw({
  imagePath,
  findSevenZip,
  sendProgress,
  setBurnProcess,
  isCancelled,
}) {
  const tmpRaw = path.join(os.tmpdir(), `rotinaboot_macos_${Date.now()}.img`);

  const dmg2img = findDmg2Img();
  if (dmg2img) {
    sendProgress(14, 'A converter .DMG para imagem raw via dmg2img...', 'info');
    await new Promise((resolve, reject) => {
      const proc = spawn(dmg2img, [imagePath, tmpRaw], { windowsHide: true });
      setBurnProcess(proc);
      proc.on('close', (code) => {
        setBurnProcess(null);
        if (isCancelled()) return reject(new Error('Cancelado'));
        if (code === 0 && fs.existsSync(tmpRaw)) resolve();
        else reject(new Error(`dmg2img falhou com código ${code}`));
      });
      proc.on('error', (err) => {
        setBurnProcess(null);
        reject(err);
      });
    });
    return { rawPath: tmpRaw, cleanupPath: tmpRaw };
  }

  const sevenZip = findSevenZip();
  if (sevenZip) {
    const tmpDir = path.join(os.tmpdir(), `rotinaboot_dmg_${Date.now()}`);
    fs.mkdirSync(tmpDir, { recursive: true });
    sendProgress(14, 'A descomprimir .DMG via 7-Zip...', 'info');

    await new Promise((resolve, reject) => {
      const proc = spawn(sevenZip, ['x', imagePath, `-o${tmpDir}`, '-y'], { windowsHide: true });
      setBurnProcess(proc);
      proc.stdout.on('data', (data) => {
        const match = data.toString().match(/(\d+)%/);
        if (match) {
          sendProgress(14 + Math.floor(parseInt(match[1], 10) * 0.06), `A descomprimir .DMG: ${match[1]}%`, 'info');
        }
      });
      proc.on('close', (code) => {
        setBurnProcess(null);
        if (isCancelled()) return reject(new Error('Cancelado'));
        if (code === 0) resolve();
        else reject(new Error(`7-Zip falhou com código ${code}`));
      });
      proc.on('error', (err) => {
        setBurnProcess(null);
        reject(err);
      });
    });

    // Procurar a maior imagem .hfs/.apfs/.img/.raw extraída
    const entries = fs
      .readdirSync(tmpDir)
      .map((name) => {
        const full = path.join(tmpDir, name);
        const st = fs.statSync(full);
        return { name, full, size: st.isFile() ? st.size : 0 };
      })
      .filter((e) => e.size > 0)
      .sort((a, b) => b.size - a.size);

    if (entries.length > 0) {
      return { rawPath: entries[0].full, cleanupPath: tmpDir };
    }
    try {
      fs.rmSync(tmpDir, { recursive: true, force: true });
    } catch {}
  }

  throw new Error(
    'Este ficheiro .DMG usa compressão avançada (LZFSE/BZip2/LZMA). Instale o 7-Zip (https://www.7-zip.org/) ou converta a imagem para .ISO/.DMG sem compressão.'
  );
}

/**
 * Limpa a unidade USB deixando-a pronta para escrita direta raw em \\.\PhysicalDriveN
 * (sem partições montadas nem bloqueios do Explorador do Windows).
 */
async function prepareDiskForRawWrite({ diskNumber, runPowerShell, getDiskpartExe, sendProgress }) {
  sendProgress(10, `A desmontar volumes e limpar tabela do Disco ${diskNumber}...`, 'info');

  const psScript = `
$ErrorActionPreference = 'Stop'
$diskNum = ${Number(diskNumber)}
Update-HostStorageCache -ErrorAction SilentlyContinue
$disk = Get-Disk -Number $diskNum
if ($disk.IsSystem -or $disk.IsBoot) {
  throw "Proteção ativa: o Disco $diskNum é um disco de sistema/arranque."
}
if ($disk.IsOffline) { Set-Disk -Number $diskNum -IsOffline $false }
if ($disk.IsReadOnly) { Set-Disk -Number $diskNum -IsReadOnly $false }
if ($disk.PartitionStyle -ne 'RAW') {
  Clear-Disk -Number $diskNum -RemoveData -RemoveOEM -Confirm:$false
}
[int64]$disk.Size
`;

  try {
    const out = await runPowerShell(psScript, 60000);
    const sizeBytes = parseInt(out.replace(/\D/g, ''), 10) || 0;
    return sizeBytes;
  } catch (err) {
    // Fallback via diskpart clean
    sendProgress(12, `A usar limpeza alternativa (Diskpart) no Disco ${diskNumber}...`, 'warn');
    const cleanScript = [
      'rescan',
      `select disk ${diskNumber}`,
      'attributes disk clear readonly',
      'clean',
      'exit',
    ].join('\r\n');
    const scriptPath = path.join(os.tmpdir(), `rotinaboot_mac_clean_${Date.now()}.txt`);
    fs.writeFileSync(scriptPath, cleanScript, 'ascii');

    try {
      await new Promise((resolve, reject) => {
        execFile(getDiskpartExe(), ['/s', scriptPath], { timeout: 60000, windowsHide: true }, (e, stdout, stderr) => {
          if (e) reject(new Error((stderr || stdout || e.message).trim()));
          else resolve();
        });
      });
    } finally {
      try {
        fs.unlinkSync(scriptPath);
      } catch {}
    }

    try {
      const sizeOut = await runPowerShell(`(Get-Disk -Number ${Number(diskNumber)}).Size`, 15000);
      return parseInt(sizeOut.replace(/\D/g, ''), 10) || 0;
    } catch {
      return 0;
    }
  }
}

/**
 * Injeta uma pasta EFI (OpenCore / Clover) na partição EFI System Partition (ESP) da USB.
 */
async function injectEfiFolderToUsb({ diskNumber, efiFolderPath, runPowerShell, sendProgress }) {
  if (!efiFolderPath || !fs.existsSync(efiFolderPath)) return;

  sendProgress(96, 'A procurar partição EFI (ESP) na unidade USB...', 'info');

  const safeEfiSrc = efiFolderPath.replace(/'/g, "''");
  const script = `
$ErrorActionPreference = 'Stop'
$diskNum = ${Number(diskNumber)}
Update-HostStorageCache -ErrorAction SilentlyContinue
Update-Disk -Number $diskNum -ErrorAction SilentlyContinue
Start-Sleep -Milliseconds 1200

$esp = Get-Partition -DiskNumber $diskNum | Where-Object {
  $_.GptType -eq '{c12a7328-f81f-11d2-ba4b-00a0c93ec93b}' -or $_.Type -eq 'System'
} | Select-Object -First 1

if (-not $esp) {
  $esp = Get-Partition -DiskNumber $diskNum | Where-Object { $_.Size -le 600MB -and $_.Size -ge 50MB } | Select-Object -First 1
}

if (-not $esp) {
  Write-Output 'NO_ESP'
  exit 0
}

$hadLetter = [bool]$esp.DriveLetter
if (-not $hadLetter) {
  $esp | Add-PartitionAccessPath -AssignDriveLetter
  Start-Sleep -Milliseconds 800
  $esp = Get-Partition -DiskNumber $diskNum -PartitionNumber $esp.PartitionNumber
}

$letter = [string]$esp.DriveLetter
if (-not $letter) {
  Write-Output 'NO_LETTER'
  exit 0
}

$src = '${safeEfiSrc}'
$leaf = Split-Path $src -Leaf
$dest = if ($leaf -ieq 'EFI') { "$($letter):\\EFI" } else { "$($letter):\\EFI" }
if (-not (Test-Path $dest)) { New-Item -ItemType Directory -Path $dest -Force | Out-Null }

if ($leaf -ieq 'EFI') {
  Copy-Item -Path "$src\\*" -Destination $dest -Recurse -Force
} else {
  Copy-Item -Path "$src\\*" -Destination $dest -Recurse -Force
}

if (-not $hadLetter) {
  Remove-PartitionAccessPath -DiskNumber $diskNum -PartitionNumber $esp.PartitionNumber -AccessPath "$($letter):\\" -ErrorAction SilentlyContinue
}
Write-Output "OK:$letter"
`;

  try {
    const res = await runPowerShell(script, 60000);
    if (res.startsWith('OK:')) {
      sendProgress(98, 'Pasta EFI (OpenCore/Clover) injetada na partição ESP com sucesso!', 'success');
    } else if (res.includes('NO_ESP')) {
      sendProgress(
        98,
        'Aviso: Nenhuma partição EFI (ESP) detetada na imagem gravada — pasta EFI não injetada.',
        'warn'
      );
    }
  } catch (err) {
    sendProgress(98, `Aviso ao injetar pasta EFI: ${err.message}`, 'warn');
  }
}

/**
 * Formata USB em modo híbrido macOS: partição EFI (200 MB FAT32) + partição principal (exFAT/FAT32)
 * e extrai o conteúdo da imagem .ISO/.DMG (ideal para OpenCore + macOS Recovery).
 */
async function formatHybridMacosUsb({ diskNumber, fileSystem, volumeLabel, createEfiPartition, runPowerShell }) {
  const safeLabel = String(volumeLabel || 'MACOSUSB')
    .replace(/[^A-Za-z0-9 _-]/g, '')
    .substring(0, 11)
    .trim() || 'MACOSUSB';
  const fsType = fileSystem === 'FAT32' ? 'FAT32' : 'exFAT';

  const script = `
$ErrorActionPreference = 'Stop'
$diskNum = ${Number(diskNumber)}
Update-HostStorageCache -ErrorAction SilentlyContinue
$disk = Get-Disk -Number $diskNum
if ($disk.IsSystem -or $disk.IsBoot) { throw "Proteção ativa: o Disco $diskNum é um disco de sistema." }
if ($disk.IsOffline) { Set-Disk -Number $diskNum -IsOffline $false }
if ($disk.IsReadOnly) { Set-Disk -Number $diskNum -IsReadOnly $false }

if ($disk.PartitionStyle -ne 'RAW') {
  Clear-Disk -Number $diskNum -RemoveData -RemoveOEM -Confirm:$false
  Start-Sleep -Milliseconds 1200
}

$disk = Get-Disk -Number $diskNum
if ($disk.PartitionStyle -eq 'RAW') {
  Initialize-Disk -Number $diskNum -PartitionStyle GPT -Confirm:$false
  Start-Sleep -Milliseconds 800
}

if ($${createEfiPartition ? 'true' : 'false'}) {
  $esp = New-Partition -DiskNumber $diskNum -Size 200MB -GptType '{c12a7328-f81f-11d2-ba4b-00a0c93ec93b}' -AssignDriveLetter
  Start-Sleep -Milliseconds 600
  Format-Volume -Partition $esp -FileSystem FAT32 -NewFileSystemLabel 'EFI' -Confirm:$false -Force | Out-Null
  $esp = Get-Partition -DiskNumber $diskNum -PartitionNumber $esp.PartitionNumber
  if ($esp.DriveLetter) {
    Remove-PartitionAccessPath -DiskNumber $diskNum -PartitionNumber $esp.PartitionNumber -AccessPath "$($esp.DriveLetter):\\" -ErrorAction SilentlyContinue
  }
}

$disk = Get-Disk -Number $diskNum
$maxFat32 = [int64]34359738368
$partParams = @{ DiskNumber = $diskNum; AssignDriveLetter = $true }
if ('${fsType}' -eq 'FAT32' -and $disk.LargestFreeExtent -gt $maxFat32) {
  $partParams['Size'] = [int64]34358689792
} else {
  $partParams['UseMaximumSize'] = $true
}

$mainPart = New-Partition @partParams
Start-Sleep -Milliseconds 1000
$mainPart = Get-Partition -DiskNumber $diskNum -PartitionNumber $mainPart.PartitionNumber
if (-not $mainPart.DriveLetter) {
  $mainPart | Add-PartitionAccessPath -AssignDriveLetter
  Start-Sleep -Milliseconds 600
  $mainPart = Get-Partition -DiskNumber $diskNum -PartitionNumber $mainPart.PartitionNumber
}
Format-Volume -Partition $mainPart -FileSystem '${fsType}' -NewFileSystemLabel '${safeLabel.replace(/'/g, "''")}' -Confirm:$false -Force | Out-Null
[string]$mainPart.DriveLetter
`;

  const out = await runPowerShell(script, 180000);
  const letter = (out || '').replace(/[^A-Za-z]/g, '').toUpperCase();
  return letter.length === 1 ? letter : null;
}

module.exports = {
  inspectMacosImage,
  prepareDiskForRawWrite,
  streamRawFileToDisk,
  streamUdifDmgToDisk,
  convertExoticDmgToRaw,
  injectEfiFolderToUsb,
  formatHybridMacosUsb,
};
