import React, { useState, useEffect, useRef } from 'react';
import {
  Play,
  X,
  Terminal,
  ShieldCheck,
  HardDrive,
  AlertTriangle,
  FileCode,
  Zap,
  ExternalLink,
  RefreshCw,
  HelpCircle,
  SlidersHorizontal,
  Command,
  FolderOpen,
  Disc,
} from 'lucide-react';
import { motion, AnimatePresence } from 'motion/react';

// --- Types ---

type AppEdition = 'windows' | 'macos';
type PartitionScheme = 'MBR' | 'GPT';
type TargetSystem = 'BIOS' | 'UEFI';
type FileSystem = 'FAT32' | 'NTFS' | 'exFAT';
type MacosWriteMode = 'raw' | 'extract';

interface LogEntry {
  id: string;
  timestamp: string;
  message: string;
  type: 'info' | 'warn' | 'error' | 'success';
}

interface DiskDrive {
  index: number;
  label: string;
  model?: string;
  volumeLabel?: string;
  letters?: string[];
  busType?: string;
  size: string;
  sizeBytes?: number;
  /** ex: "\\\\.\\PhysicalDrive1" */
  path: string;
}

interface WindowsCustomOptions {
  bypassHardware: boolean;
  bypassNRO: boolean;
  createLocalAccount: boolean;
  localUsername: string;
  copyRegionalSettings: boolean;
  disableDataCollection: boolean;
  disableBitLocker: boolean;
  qolImprovements: boolean;
  useUefiCa2023: boolean;
  applySkuSiPolicy: boolean;
  bypassWin11Onboarding: boolean;
}

interface MacosCustomOptions {
  writeMode: MacosWriteMode;
  autoDecompressDmg: boolean;
  verifyWrite: boolean;
  createEfiPartition: boolean;
  injectEfi: boolean;
  efiFolderPath: string;
}

interface MacosImageInfo {
  fileName: string;
  ext: string;
  fileSize: number;
  uncompressedSize: number;
  format: string;
  formatLabel: string;
  codecs: string[];
  partitions: number;
  nativeZlibStreamSupported: boolean;
  error?: string;
}

interface SystemInfo {
  username: string;
  version: string;
  platform: string;
  edition?: AppEdition;
}

declare global {
  interface Window {
    electronAPI?: {
      platform?: string;
      getSystemInfo?: () => Promise<SystemInfo>;
      listDrives: () => Promise<DiskDrive[]>;
      formatAndBurn: (opts: {
        isoPath: string;
        drivePath: string;
        partitionScheme: string;
        targetSystem: string;
        fileSystem: string;
        volumeLabel: string;
        edition?: AppEdition;
        windowsOptions?: WindowsCustomOptions;
        macosOptions?: MacosCustomOptions;
      }) => void;
      onProgress: (
        cb: (data: { percent: number; message: string; type: string; done?: boolean }) => void
      ) => void;
      offProgress: () => void;
      cancelBurn: () => void;
      selectIso: () => Promise<string | null>;
      selectEfiFolder?: () => Promise<string | null>;
      inspectMacosImage?: (imagePath: string) => Promise<MacosImageInfo | null>;
    };
  }
}

const DEFAULT_WINDOWS_OPTIONS: WindowsCustomOptions = {
  bypassHardware: true,
  bypassNRO: true,
  createLocalAccount: true,
  localUsername: '',
  copyRegionalSettings: false,
  disableDataCollection: false,
  disableBitLocker: false,
  qolImprovements: false,
  useUefiCa2023: false,
  applySkuSiPolicy: false,
  bypassWin11Onboarding: false,
};

const DEFAULT_MACOS_OPTIONS: MacosCustomOptions = {
  writeMode: 'raw',
  autoDecompressDmg: true,
  verifyWrite: false,
  createEfiPartition: true,
  injectEfi: false,
  efiFolderPath: '',
};

const INITIAL_EDITION: AppEdition =
  import.meta.env.VITE_APP_EDITION === 'macos' ? 'macos' : 'windows';

// --- Main Component ---

export default function App() {
  const [edition, setEdition] = useState<AppEdition>(INITIAL_EDITION);
  const isMacEdition = edition === 'macos';

  // Real State
  const [isoPath, setIsoPath] = useState<string | null>(null);
  const [isoName, setIsoName] = useState<string>('');
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [macosImageInfo, setMacosImageInfo] = useState<MacosImageInfo | null>(null);
  const [drives, setDrives] = useState<DiskDrive[]>([]);
  const [selectedDrive, setSelectedDrive] = useState<string>('');
  const [isLoadingDrives, setIsLoadingDrives] = useState(false);

  // Settings
  const [partitionScheme, setPartitionScheme] = useState<PartitionScheme>('GPT');
  const [targetSystem, setTargetSystem] = useState<TargetSystem>('UEFI');
  const [volumeLabel, setVolumeLabel] = useState(INITIAL_EDITION === 'macos' ? 'MACOSUSB' : 'ROTINABOOT');
  const [fileSystem, setFileSystem] = useState<FileSystem>(INITIAL_EDITION === 'macos' ? 'exFAT' : 'FAT32');

  // Windows & macOS Customization Options
  const [winOptions, setWinOptions] = useState<WindowsCustomOptions>(DEFAULT_WINDOWS_OPTIONS);
  const [macOptions, setMacOptions] = useState<MacosCustomOptions>(DEFAULT_MACOS_OPTIONS);
  const [showOptionsModal, setShowOptionsModal] = useState(false);
  const [modalMode, setModalMode] = useState<'configure' | 'burn'>('burn');
  const [appVersion, setAppVersion] = useState('1.2.1');

  // App State
  const [isBurning, setIsBurning] = useState(false);
  const isBurningRef = useRef(false);
  const [progress, setProgress] = useState(0);
  const [statusText, setStatusText] = useState('Pronto');
  const [showLogs, setShowLogs] = useState(false);
  const [logs, setLogs] = useState<LogEntry[]>([]);
  const [isIframe, setIsIframe] = useState(false);
  const [isElectron, setIsElectron] = useState(false);

  const logContainerRef = useRef<HTMLDivElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const activeWinOptionsCount = [
    winOptions.bypassWin11Onboarding,
    winOptions.bypassHardware,
    winOptions.bypassNRO,
    winOptions.createLocalAccount && Boolean(winOptions.localUsername.trim()),
    winOptions.copyRegionalSettings,
    winOptions.disableDataCollection,
    winOptions.disableBitLocker,
    winOptions.qolImprovements,
    winOptions.useUefiCa2023,
    winOptions.applySkuSiPolicy,
  ].filter(Boolean).length;

  const activeMacOptionsCount = [
    macOptions.autoDecompressDmg,
    macOptions.verifyWrite,
    macOptions.writeMode === 'extract' && macOptions.createEfiPartition,
    macOptions.injectEfi && Boolean(macOptions.efiFolderPath),
  ].filter(Boolean).length;

  // Check for environment on mount
  useEffect(() => {
    setIsIframe(window.self !== window.top);
    const electron = !!window.electronAPI;
    setIsElectron(electron);

    if (electron) {
      loadDrives();

      if (window.electronAPI?.getSystemInfo) {
        window.electronAPI
          .getSystemInfo()
          .then((info) => {
            if (info?.edition === 'macos' || info?.edition === 'windows') {
              setEdition(info.edition);
              if (info.edition === 'macos') {
                setFileSystem('exFAT');
                setVolumeLabel((prev) => (prev === 'ROTINABOOT' ? 'MACOSUSB' : prev));
                document.title = 'RotinaBoot macOS';
              } else {
                document.title = 'RotinaBoot Pro';
              }
            }
            if (info?.username) {
              setWinOptions((prev) => ({
                ...prev,
                localUsername: prev.localUsername || info.username,
              }));
            }
            if (info?.version) {
              setAppVersion(info.version);
            }
          })
          .catch(() => {});
      }

      const handleProgress = (data: {
        percent: number;
        message: string;
        type: string;
        done?: boolean;
      }) => {
        setProgress(data.percent);
        setStatusText(data.message);
        addLog(data.message, data.type as LogEntry['type']);

        if (data.done || data.percent >= 100 || (data.type === 'error' && data.percent === 0)) {
          isBurningRef.current = false;
          setIsBurning(false);
        }
      };

      window.electronAPI!.onProgress(handleProgress);

      const handleFocus = () => {
        if (!isBurningRef.current) {
          loadDrives(true);
        }
      };
      window.addEventListener('focus', handleFocus);

      return () => {
        window.removeEventListener('focus', handleFocus);
        window.electronAPI!.offProgress();
      };
    }
  }, []);

  // Auto-update label when image changes
  useEffect(() => {
    if (isoName) {
      const baseName = isoName
        .split('.')[0]
        .substring(0, 11)
        .toUpperCase()
        .replace(/[^A-Z0-9_]/g, '_');
      setVolumeLabel(baseName || (isMacEdition ? 'MACOSUSB' : 'BOOTUSB'));
    }
  }, [isoName, isMacEdition]);

  useEffect(() => {
    if (selectedFile) {
      const baseName = selectedFile.name
        .split('.')[0]
        .substring(0, 11)
        .toUpperCase()
        .replace(/[^A-Z0-9_]/g, '_');
      setVolumeLabel(baseName || (isMacEdition ? 'MACOSUSB' : 'BOOTUSB'));
      addLog(
        `Ficheiro carregado: ${selectedFile.name} (${(selectedFile.size / (1024 * 1024 * 1024)).toFixed(2)} GB)`,
        'info'
      );
    }
  }, [selectedFile, isMacEdition]);

  // Scroll to bottom of logs
  useEffect(() => {
    if (logContainerRef.current) {
      logContainerRef.current.scrollTop = logContainerRef.current.scrollHeight;
    }
  }, [logs]);

  const addLog = (message: string, type: LogEntry['type'] = 'info') => {
    const newEntry: LogEntry = {
      id: Math.random().toString(36).slice(2, 8),
      timestamp: new Date().toLocaleTimeString(),
      message,
      type,
    };
    setLogs((prev) => [...prev, newEntry]);
  };

  const loadDrives = async (silent = false) => {
    if (!window.electronAPI) return;
    setIsLoadingDrives(true);
    if (!silent) addLog('A detetar unidades USB...', 'info');
    try {
      const list = await window.electronAPI.listDrives();
      setDrives(list);
      if (list.length > 0) {
        setSelectedDrive((prev) =>
          list.some((d) => d.path === prev) ? prev : list[0].path
        );
        if (!silent) addLog(`${list.length} unidade(s) USB detetada(s).`, 'success');
      } else {
        setSelectedDrive('');
        if (!silent) addLog('Nenhuma unidade USB encontrada. Ligue uma Pen Drive.', 'warn');
      }
    } catch (err) {
      if (!silent) addLog(`Erro ao listar unidades: ${err}`, 'error');
    } finally {
      setIsLoadingDrives(false);
    }
  };

  const selectImageElectron = async () => {
    if (!window.electronAPI) return;
    const picked = await window.electronAPI.selectIso();
    if (picked) {
      setIsoPath(picked);
      setIsoName(picked.split(/[\\/]/).pop() || picked);
      setMacosImageInfo(null);
      addLog(`Imagem selecionada: ${picked}`, 'info');

      if (isMacEdition && window.electronAPI.inspectMacosImage) {
        const info = await window.electronAPI.inspectMacosImage(picked);
        if (info && !info.error) {
          setMacosImageInfo(info);
          addLog(
            `Formato macOS detetado: ${info.formatLabel} (${(info.uncompressedSize / 1024 ** 3).toFixed(2)} GB)`,
            'success'
          );
        }
      }
    }
  };

  const selectEfiFolderElectron = async () => {
    if (!window.electronAPI?.selectEfiFolder) return;
    const folder = await window.electronAPI.selectEfiFolder();
    if (folder) {
      setMacOptions((prev) => ({
        ...prev,
        injectEfi: true,
        efiFolderPath: folder,
      }));
      addLog(`Pasta EFI selecionada: ${folder}`, 'info');
    }
  };

  const handleStartClick = () => {
    const hasISO = isElectron ? !!isoPath : !!selectedFile;
    const hasDrive = isElectron ? !!selectedDrive : true;

    if (!hasISO) {
      addLog(
        isMacEdition
          ? 'Erro: Por favor, selecione uma imagem macOS (.dmg ou .iso) primeiro.'
          : 'Erro: Por favor, selecione um ficheiro ISO primeiro.',
        'error'
      );
      setShowLogs(true);
      return;
    }

    if (isElectron && !hasDrive) {
      addLog('Erro: Por favor, selecione uma unidade USB de destino.', 'error');
      setShowLogs(true);
      return;
    }

    setModalMode('burn');
    setShowOptionsModal(true);
  };

  const confirmAndBurn = async () => {
    setShowOptionsModal(false);

    const driveName = isElectron
      ? drives.find((d) => d.path === selectedDrive)?.label || selectedDrive
      : 'USB Virtual';

    let customSummary = '';
    const activeLabels: string[] = [];

    if (isMacEdition) {
      activeLabels.push(
        macOptions.writeMode === 'raw'
          ? '• Modo: Gravação Direta Raw / Bloco-a-Bloco (GPT/HFS+/APFS)'
          : `• Modo: Híbrido macOS (GPT + ${macOptions.createEfiPartition ? 'ESP 200MB + ' : ''}${fileSystem})`
      );
      if (macOptions.autoDecompressDmg) activeLabels.push('• Descompressão automática de .DMG (UDIF)');
      if (macOptions.verifyWrite) activeLabels.push('• Verificação de integridade SHA-256');
      if (macOptions.injectEfi && macOptions.efiFolderPath) {
        activeLabels.push(`• Injetar pasta EFI: ${macOptions.efiFolderPath}`);
      }
      customSummary = `\nOpções macOS:\n${activeLabels.join('\n')}\n`;
    } else {
      if (winOptions.bypassWin11Onboarding) {
        activeLabels.push('• Bypass Windows 11 onboarding (autounattend.xml na raiz da USB)');
      }
      if (winOptions.bypassHardware) activeLabels.push('• Remover requisito 4GB RAM, Arranque Seguro e TPM 2.0');
      if (winOptions.bypassNRO) activeLabels.push('• Remover requisito de conta Microsoft online');
      if (winOptions.createLocalAccount && winOptions.localUsername.trim()) {
        activeLabels.push(`• Criar conta local: ${winOptions.localUsername.trim()}`);
      }
      if (winOptions.copyRegionalSettings) activeLabels.push('• Copiar opções regionais deste utilizador');
      if (winOptions.disableDataCollection) activeLabels.push('• Desativar recolha de dados');
      if (winOptions.disableBitLocker) activeLabels.push('• Desativar encriptação automática BitLocker');
      if (winOptions.qolImprovements) activeLabels.push('• Melhorias na QoL (Copilot, OneDrive, Outlook, etc.)');
      if (winOptions.useUefiCa2023) activeLabels.push('• Carregadores Windows UEFI CA 2023');
      if (winOptions.applySkuSiPolicy) activeLabels.push('• Aplicar SkuSiPolicy.p7b (KB5042562)');

      if (activeLabels.length > 0) {
        customSummary = `\nPersonalização Windows:\n${activeLabels.join('\n')}\n`;
      }
    }

    const confirmFormat = window.confirm(
      `⚠️ AVISO CRÍTICO ⚠️\n\nTODOS OS DADOS EM "${driveName}" SERÃO PERMANENTEMENTE ELIMINADOS.\n\n` +
        `Imagem: ${isElectron ? isoName : selectedFile?.name}\n` +
        (isMacEdition
          ? `Edição: RotinaBoot macOS (.dmg / .iso)\n`
          : `Esquema: ${partitionScheme} | Sistema: ${targetSystem} | FS: ${fileSystem}\n`) +
        `${customSummary}\nDeseja continuar?`
    );

    if (!confirmFormat) {
      addLog('Processo cancelado pelo utilizador.', 'warn');
      return;
    }

    isBurningRef.current = true;
    setIsBurning(true);
    setProgress(0);
    setLogs([]);
    setStatusText('A iniciar...');

    addLog(
      isMacEdition
        ? `Iniciando criação de pen USB macOS (${macOptions.writeMode === 'raw' ? 'Raw/Bloco-a-Bloco' : 'Híbrido'})...`
        : `Iniciando criação de bootable ${partitionScheme}/${targetSystem}...`,
      'info'
    );

    if (isElectron && isoPath) {
      window.electronAPI!.formatAndBurn({
        isoPath,
        drivePath: selectedDrive,
        partitionScheme,
        targetSystem,
        fileSystem,
        volumeLabel,
        edition,
        windowsOptions: isMacEdition ? undefined : winOptions,
        macosOptions: isMacEdition ? macOptions : undefined,
      });
    } else {
      // Modo Simulação (Browser)
      addLog(
        '⚠️ Modo Simulação: Sem acesso nativo ao disco. Use o App Desktop para escrita real.',
        'warn'
      );

      const steps = isMacEdition
        ? [
            { msg: 'A analisar cabeçalho .DMG / .ISO macOS...', duration: 1000 },
            { msg: `A limpar tabela de partições em ${driveName}...`, duration: 1200 },
            { msg: 'A descomprimir e gravar blocos macOS (GPT/HFS+/APFS)...', duration: 2200 },
            { msg: 'A verificar integridade SHA-256...', duration: 1200 },
          ]
        : [
            { msg: 'A calcular checksum da ISO...', duration: 1000 },
            { msg: `A formatar drive USB (${driveName})...`, duration: 1500 },
            { msg: `A criar tabela de partições ${partitionScheme}...`, duration: 1000 },
            { msg: 'A copiar ficheiros de arranque para a Pen...', duration: 1800 },
          ];

      let currentProgress = 0;
      const totalSteps = steps.length * 10;
      const progressPerSubStep = 100 / totalSteps;

      for (const step of steps) {
        if (!isBurningRef.current) break;
        setStatusText(step.msg);
        addLog(step.msg);

        for (let j = 0; j < 10; j++) {
          if (!isBurningRef.current) break;
          await new Promise((r) => setTimeout(r, step.duration / 10));
          currentProgress += progressPerSubStep;
          setProgress(Math.min(currentProgress, 100));
        }
      }

      if (isBurningRef.current) {
        addLog('SIMULAÇÃO CONCLUÍDA. (Nenhuma escrita real foi efetuada)', 'success');
        setStatusText('Pronto');
        isBurningRef.current = false;
        setIsBurning(false);
      }
    }
  };

  // Theme tokens per edition
  const theme = isMacEdition
    ? {
        border: 'border-purple-600',
        glow: 'bg-purple-500/15',
        logoBg: 'bg-gradient-to-br from-indigo-600 to-fuchsia-600 shadow-purple-200',
        accentText: 'text-purple-600',
        sectionBox: 'bg-purple-50/50 dark:bg-purple-900/10 border-purple-100/70 dark:border-purple-900/30',
        sectionTitle: 'text-purple-700 dark:text-purple-400',
        refreshBtn: 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400 hover:bg-purple-200 dark:hover:bg-purple-900/50',
        primaryBtn: 'bg-gradient-to-r from-indigo-600 to-fuchsia-600 hover:from-indigo-700 hover:to-fuchsia-700 shadow-purple-200',
        pillBtn: 'border-purple-200 dark:border-purple-800/60 bg-purple-50/60 dark:bg-purple-900/15 hover:bg-purple-100/70 dark:hover:bg-purple-900/30',
        badgeBg: 'bg-purple-600',
        progressBar: 'bg-gradient-to-r from-indigo-600 to-fuchsia-600 shadow-[0_0_10px_rgba(168,85,247,0.35)]',
        checkboxAccent: 'accent-purple-600',
        logActive: 'bg-purple-600 text-white',
      }
    : {
        border: 'border-blue-500',
        glow: 'bg-blue-500/10',
        logoBg: 'bg-blue-600 shadow-blue-200',
        accentText: 'text-blue-600',
        sectionBox: 'bg-blue-50/50 dark:bg-blue-900/10 border-blue-100/50 dark:border-blue-900/30',
        sectionTitle: 'text-blue-700 dark:text-blue-400',
        refreshBtn: 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 hover:bg-blue-200 dark:hover:bg-blue-900/50',
        primaryBtn: 'bg-blue-600 hover:bg-blue-700 shadow-blue-200',
        pillBtn: 'border-blue-200 dark:border-blue-800/60 bg-blue-50/60 dark:bg-blue-900/15 hover:bg-blue-100/70 dark:hover:bg-blue-900/30',
        badgeBg: 'bg-blue-600',
        progressBar: 'bg-blue-600 shadow-[0_0_10px_rgba(37,99,235,0.3)]',
        checkboxAccent: 'accent-blue-600',
        logActive: 'bg-blue-600 text-white',
      };

  return (
    <div className="min-h-screen py-6 flex flex-col items-center justify-center p-4 bg-[#f8fafc] dark:bg-[#0f172a]">
      <motion.div
        initial={{ opacity: 0, scale: 0.98 }}
        animate={{ opacity: 1, scale: 1 }}
        className={`w-full max-w-[520px] rufus-panel bg-white dark:bg-[#1e293b] border-2 ${theme.border} shadow-2xl relative overflow-hidden`}
      >
        {/* Subtle background glow */}
        <div
          className={`absolute -top-24 -right-24 w-48 h-48 ${theme.glow} blur-3xl rounded-full pointer-events-none`}
        />

        {/* Header */}
        <div className="relative flex items-center justify-between mb-5 pb-4 border-b border-gray-100 dark:border-gray-800">
          <div className="flex items-center gap-3">
            <div className={`${theme.logoBg} p-2.5 rounded-xl text-white shadow-lg dark:shadow-none`}>
              {isMacEdition ? <Command size={22} /> : <Zap size={22} fill="white" />}
            </div>
            <div>
              <h1 className="text-xl font-black text-gray-800 dark:text-gray-100 tracking-tight">
                RotinaBoot{' '}
                <span className={theme.accentText}>{isMacEdition ? 'macOS' : 'Pro'}</span>
              </h1>
              <span className="text-[10px] text-gray-400 uppercase font-black tracking-widest">
                {isMacEdition ? 'macOS .DMG / .ISO USB Studio' : 'USB Forge Studio'}
              </span>
            </div>
          </div>
          <div className="flex gap-1 border-l border-gray-100 dark:border-gray-800 pl-4 py-1">
            {isIframe && (
              <a
                href={window.location.href}
                target="_blank"
                rel="noopener noreferrer"
                className="p-2 rounded-lg transition-all hover:bg-blue-600 hover:text-white text-blue-500 bg-blue-50 dark:bg-blue-900/20"
                title="Abrir em Nova Aba (Necessário para USB)"
              >
                <ExternalLink size={18} />
              </a>
            )}
            <button
              onClick={() => setShowLogs(!showLogs)}
              className={`p-2 rounded-lg transition-all ${
                showLogs
                  ? theme.logActive
                  : 'hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-400'
              }`}
              title="Mostrar Consola de Log"
            >
              <Terminal size={18} />
            </button>
          </div>
        </div>

        {/* Environment Badge */}
        {!isElectron && (
          <div className="mb-4 flex items-center gap-2 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 text-yellow-700 dark:text-yellow-400 text-[10px] font-bold uppercase tracking-widest px-3 py-2 rounded-lg">
            <AlertTriangle size={12} />
            Modo Simulação — Para escrita real, use o App Desktop
          </div>
        )}
        {isElectron && (
          <div className="mb-4 flex items-center gap-2 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-[10px] font-bold uppercase tracking-widest px-3 py-2 rounded-lg">
            <ShieldCheck size={12} />
            {isMacEdition
              ? 'Modo Nativo macOS — Suporte a .DMG (UDIF) e .ISO ativo'
              : 'Modo Nativo — Acesso completo ao hardware USB ativo'}
          </div>
        )}

        <div className="relative space-y-5">
          {/* Hardware & Image */}
          <section className={`p-4 rounded-xl border ${theme.sectionBox}`}>
            <div className={`rufus-section-title font-bold mb-3 ${theme.sectionTitle}`}>
              <HardDrive size={14} /> Seleção de Hardware e Imagem
            </div>
            <div className="space-y-4">
              {/* Drive selector */}
              <div className="flex gap-2 items-end">
                <div className="flex-1 min-w-0">
                  <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                    Dispositivo USB
                  </label>
                  {isElectron ? (
                    <select
                      value={selectedDrive}
                      onChange={(e) => setSelectedDrive(e.target.value)}
                      disabled={isBurning || isLoadingDrives}
                      className="rufus-input h-10 border-gray-200 dark:border-gray-700 font-medium cursor-pointer truncate"
                    >
                      {drives.length === 0 && (
                        <option value="">— Nenhuma unidade USB encontrada —</option>
                      )}
                      {drives.map((d) => (
                        <option key={d.path} value={d.path}>
                          {d.label} [{d.size}]
                        </option>
                      ))}
                    </select>
                  ) : (
                    <select
                      disabled
                      className="rufus-input h-10 border-gray-200 dark:border-gray-700 font-medium opacity-60"
                    >
                      <option>USB Virtual Simulation [32.0 GB]</option>
                    </select>
                  )}
                </div>
                {isElectron && (
                  <button
                    onClick={() => loadDrives(false)}
                    disabled={isBurning || isLoadingDrives}
                    className={`h-10 px-3 rounded-lg transition-all disabled:opacity-50 ${theme.refreshBtn}`}
                    title="Atualizar lista de drives USB"
                  >
                    <RefreshCw size={16} className={isLoadingDrives ? 'animate-spin' : ''} />
                  </button>
                )}
              </div>

              {/* Image selector */}
              <div className="space-y-1.5">
                <div className="flex gap-2">
                  <div className="flex-1 min-w-0">
                    <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                      {isMacEdition
                        ? 'Imagem macOS (.DMG / .ISO / .CDR / .IMG)'
                        : 'Imagem ISO / Imagem de Boot'}
                    </label>
                    <div className="relative group">
                      <div
                        className={`rufus-input h-10 border-gray-200 dark:border-gray-700 flex items-center pl-10 pr-3 truncate ${
                          !(isoName || selectedFile)
                            ? 'text-gray-400 italic'
                            : 'text-gray-700 dark:text-gray-300'
                        }`}
                        title={isoPath || selectedFile?.name || ''}
                      >
                        {isElectron
                          ? isoName || 'Nenhum ficheiro selecionado...'
                          : selectedFile
                            ? selectedFile.name
                            : 'Nenhum ficheiro selecionado...'}
                      </div>
                      {isMacEdition ? (
                        <Disc size={18} className="absolute left-3 top-2.5 text-purple-400" />
                      ) : (
                        <FileCode size={18} className="absolute left-3 top-2.5 text-gray-400" />
                      )}
                      {!isElectron && (
                        <input
                          type="file"
                          accept={isMacEdition ? '.dmg,.iso,.img,.cdr,.raw' : '.iso,.img,.zip'}
                          className="hidden"
                          ref={fileInputRef}
                          onChange={(e) => setSelectedFile(e.target.files?.[0] || null)}
                        />
                      )}
                    </div>
                  </div>
                  <button
                    onClick={isElectron ? selectImageElectron : () => fileInputRef.current?.click()}
                    disabled={isBurning}
                    className={`mt-5 px-4 text-white rounded-lg font-bold text-xs shadow-md dark:shadow-none transition-all uppercase shrink-0 ${theme.primaryBtn}`}
                  >
                    Selecionar
                  </button>
                </div>

                {/* macOS detected image badge */}
                {isMacEdition && macosImageInfo && (
                  <div className="flex items-center justify-between text-[10px] px-2.5 py-1.5 rounded-lg bg-purple-100/70 dark:bg-purple-900/30 text-purple-800 dark:text-purple-200 font-semibold">
                    <span className="truncate">{macosImageInfo.formatLabel}</span>
                    <span className="shrink-0 ml-2 font-mono">
                      {(macosImageInfo.uncompressedSize / 1024 ** 3).toFixed(2)} GB
                    </span>
                  </div>
                )}
              </div>

              {/* Mode / Partition selectors */}
              {isMacEdition ? (
                <div>
                  <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                    Modo de Gravação macOS
                  </label>
                  <select
                    value={macOptions.writeMode}
                    onChange={(e) =>
                      setMacOptions((prev) => ({
                        ...prev,
                        writeMode: e.target.value as MacosWriteMode,
                      }))
                    }
                    disabled={isBurning}
                    className="rufus-input border-gray-200 dark:border-gray-700"
                  >
                    <option value="raw">
                      Gravação Direta Raw / Bloco-a-Bloco (Recomendado — GPT/HFS+/APFS)
                    </option>
                    <option value="extract">
                      Modo Híbrido (GPT + Partição EFI 200MB + FAT32/exFAT)
                    </option>
                  </select>
                </div>
              ) : (
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                      Esquema de Partição
                    </label>
                    <select
                      value={partitionScheme}
                      onChange={(e) => setPartitionScheme(e.target.value as PartitionScheme)}
                      disabled={isBurning}
                      className="rufus-input border-gray-200 dark:border-gray-700"
                    >
                      <option value="GPT">GPT (Moderno)</option>
                      <option value="MBR">MBR (Legado)</option>
                    </select>
                  </div>
                  <div>
                    <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                      Sistema de Destino
                    </label>
                    <select
                      value={targetSystem}
                      onChange={(e) => setTargetSystem(e.target.value as TargetSystem)}
                      disabled={isBurning}
                      className="rufus-input border-gray-200 dark:border-gray-700"
                    >
                      <option value="UEFI">UEFI (Não CSM)</option>
                      <option value="BIOS">BIOS (Modo Legado)</option>
                    </select>
                  </div>
                </div>
              )}
            </div>
          </section>

          {/* Format Settings */}
          <section className="px-2">
            <div className="rufus-section-title text-gray-400 font-bold text-[9px]">
              {isMacEdition ? 'Opções de Preparação macOS' : 'Opções de Formatação Pro'}
            </div>
            <div className="space-y-4">
              {(!isMacEdition || macOptions.writeMode === 'extract') && (
                <div className="grid grid-cols-2 gap-4">
                  <div className="col-span-2">
                    <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                      Rótulo do Volume
                    </label>
                    <input
                      type="text"
                      value={volumeLabel}
                      onChange={(e) =>
                        setVolumeLabel(
                          e.target.value
                            .toUpperCase()
                            .replace(/[^A-Z0-9_]/g, '_')
                            .substring(0, 11)
                        )
                      }
                      disabled={isBurning}
                      maxLength={11}
                      className="rufus-input h-10 border-gray-200 dark:border-gray-700"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                      Sist. Ficheiros
                    </label>
                    <select
                      value={fileSystem}
                      onChange={(e) => setFileSystem(e.target.value as FileSystem)}
                      disabled={isBurning}
                      className="rufus-input border-gray-200 dark:border-gray-700"
                    >
                      {isMacEdition ? (
                        <>
                          <option value="exFAT">exFAT (Recomendado macOS)</option>
                          <option value="FAT32">FAT32</option>
                        </>
                      ) : (
                        <>
                          <option value="FAT32">FAT32 (Recomendado)</option>
                          <option value="NTFS">NTFS</option>
                          <option value="exFAT">exFAT</option>
                        </>
                      )}
                    </select>
                  </div>
                  <div>
                    <label className="text-[10px] font-bold text-gray-400 uppercase mb-1 block">
                      Tam. Cluster
                    </label>
                    <select
                      disabled
                      className="rufus-input border-gray-200 dark:border-gray-700 opacity-60"
                    >
                      <option>Padrão (4096 bytes)</option>
                    </select>
                  </div>
                </div>
              )}

              {/* Quick Customization Options Button */}
              <button
                type="button"
                onClick={() => {
                  setModalMode('configure');
                  setShowOptionsModal(true);
                }}
                disabled={isBurning}
                className={`w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl border transition-all text-left disabled:opacity-50 ${theme.pillBtn}`}
              >
                <div className="flex items-center gap-2.5">
                  <SlidersHorizontal size={15} className={`${theme.accentText} shrink-0`} />
                  <div>
                    <div className="text-xs font-bold text-gray-800 dark:text-gray-100">
                      {isMacEdition
                        ? 'Opções de Imagem macOS'
                        : 'Experiência do Utilizador Windows'}
                    </div>
                    <div className="text-[10px] text-gray-500 dark:text-gray-400">
                      {isMacEdition
                        ? 'Descompressão UDIF .DMG, verificação SHA-256, injeção EFI OpenCore/Clover...'
                        : 'Personalizar requisitos TPM, conta local, privacidade, QoL, UEFI CA 2023...'}
                    </div>
                  </div>
                </div>
                <span
                  className={`text-[10px] font-black uppercase px-2 py-0.5 rounded-full text-white shrink-0 ${theme.badgeBg}`}
                >
                  {isMacEdition
                    ? `${activeMacOptionsCount} ativa${activeMacOptionsCount === 1 ? '' : 's'}`
                    : `${activeWinOptionsCount} ativa${activeWinOptionsCount === 1 ? '' : 's'}`}
                </span>
              </button>
            </div>
          </section>

          {/* Progress & Actions */}
          <section className="pt-2 space-y-4">
            <div className="flex flex-col gap-1.5">
              <div className="flex justify-between text-[10px] font-black text-gray-400 uppercase tracking-widest gap-2">
                <span
                  className={`truncate ${
                    isBurning ? `${theme.accentText} animate-pulse` : ''
                  }`}
                >
                  {statusText}
                </span>
                <span className="shrink-0">{Math.round(progress)}%</span>
              </div>
              <div className="h-3 w-full bg-gray-100 dark:bg-gray-800 rounded-full overflow-hidden border border-gray-200 dark:border-gray-700 p-0.5">
                <motion.div
                  initial={{ width: 0 }}
                  animate={{ width: `${progress}%` }}
                  className={`h-full rounded-full transition-all ${
                    progress === 100
                      ? 'bg-green-500 shadow-[0_0_10px_rgba(34,197,94,0.5)]'
                      : theme.progressBar
                  }`}
                />
              </div>
            </div>

            <div className="flex gap-3">
              {!isBurning ? (
                <button
                  onClick={handleStartClick}
                  className={`flex-1 text-white font-black py-3.5 rounded-xl shadow-lg dark:shadow-none flex items-center justify-center gap-2 transition-all active:scale-95 group ${theme.primaryBtn}`}
                >
                  <Play
                    size={18}
                    fill="white"
                    className="group-hover:scale-110 transition-transform"
                  />{' '}
                  INICIAR
                </button>
              ) : (
                <button
                  onClick={() => {
                    isBurningRef.current = false;
                    if (window.electronAPI) window.electronAPI.cancelBurn();
                    setIsBurning(false);
                    setStatusText('Cancelado');
                    addLog('Operação cancelada pelo utilizador.', 'error');
                  }}
                  className="flex-1 bg-red-500 hover:bg-red-600 text-white font-black py-3.5 rounded-xl shadow-lg shadow-red-100 dark:shadow-none flex items-center justify-center gap-2 transition-all"
                >
                  <X size={18} /> CANCELAR
                </button>
              )}
            </div>
          </section>
        </div>

        {/* Dynamic Log Drawer */}
        <AnimatePresence>
          {showLogs && (
            <motion.div
              initial={{ height: 0, opacity: 0 }}
              animate={{ height: 190, opacity: 1 }}
              exit={{ height: 0, opacity: 0 }}
              className="mt-5 font-mono text-[10px] bg-gray-900 text-gray-300 rounded-xl p-3 overflow-y-auto border-2 border-gray-800 shadow-inner"
              ref={logContainerRef}
            >
              {logs.map((log) => (
                <div key={log.id} className="mb-1 leading-relaxed">
                  <span className="text-gray-500">[{log.timestamp}]</span>{' '}
                  <span
                    className={
                      log.type === 'success'
                        ? 'text-green-400'
                        : log.type === 'warn'
                          ? 'text-yellow-400'
                          : log.type === 'error'
                            ? 'text-red-400 font-bold'
                            : ''
                    }
                  >
                    {log.message}
                  </span>
                </div>
              ))}
              {logs.length === 0 && (
                <div className="text-center py-10 opacity-20 italic">
                  A aguardar eventos de sistema...
                </div>
              )}
            </motion.div>
          )}
        </AnimatePresence>

        <div className="mt-6 pt-4 border-t border-gray-100 dark:border-gray-800 flex items-center justify-between text-[10px] text-gray-400 font-black uppercase tracking-widest">
          <div className="flex items-center gap-1.5">
            <ShieldCheck size={12} className="text-green-500" />{' '}
            {isElectron ? 'Kernel Nativo' : 'Modo Simulação'}
          </div>
          <div className="flex gap-3 items-center">
            <span className={theme.accentText}>
              {isMacEdition ? `macOS v${appVersion}` : `v${appVersion}`}
            </span>
            <span className="bg-gray-100 dark:bg-gray-800 px-2 py-0.5 rounded text-gray-500">
              Stable Build
            </span>
          </div>
        </div>
      </motion.div>

      {/* Modal: Opções Windows ou macOS */}
      <AnimatePresence>
        {showOptionsModal && (
          <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 backdrop-blur-[2px] p-4"
          >
            <motion.div
              initial={{ opacity: 0, scale: 0.96, y: 8 }}
              animate={{ opacity: 1, scale: 1, y: 0 }}
              exit={{ opacity: 0, scale: 0.96, y: 8 }}
              className="w-full max-w-[500px] bg-white dark:bg-[#1e293b] border border-gray-200 dark:border-gray-700 rounded-xl shadow-2xl overflow-hidden"
            >
              {/* Modal Title Bar */}
              <div className="flex items-center justify-between px-4 py-3 bg-gray-50 dark:bg-[#0f172a] border-b border-gray-200 dark:border-gray-800">
                <span className="text-xs font-bold text-gray-800 dark:text-gray-100">
                  {isMacEdition ? 'Opções de Imagem macOS' : 'Experiência do Utilizador Windows'}
                </span>
                <button
                  onClick={() => setShowOptionsModal(false)}
                  className="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 p-1 rounded"
                  aria-label="Fechar"
                >
                  <X size={16} />
                </button>
              </div>

              {/* Modal Body */}
              <div className="p-4 flex gap-3.5 max-h-[75vh] overflow-y-auto">
                <div className="shrink-0 pt-0.5">
                  <div
                    className={`w-9 h-9 rounded-full text-white flex items-center justify-center shadow ${
                      isMacEdition
                        ? 'bg-gradient-to-br from-indigo-600 to-fuchsia-600'
                        : 'bg-blue-600'
                    }`}
                  >
                    {isMacEdition ? <Command size={20} /> : <HelpCircle size={22} />}
                  </div>
                </div>

                {isMacEdition ? (
                  <div className="flex-1 space-y-3 text-[12px] text-gray-800 dark:text-gray-200">
                    <p className="font-semibold text-gray-900 dark:text-gray-100">
                      Personalizar gravação da imagem macOS?
                    </p>

                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Deteta automaticamente ficheiros .DMG comprimidos (Apple UDIF zlib) e descomprime em fluxo direto para a pen USB, usando 7-Zip/dmg2img para codecs avançados."
                    >
                      <input
                        type="checkbox"
                        checked={macOptions.autoDecompressDmg}
                        onChange={(e) =>
                          setMacOptions((prev) => ({
                            ...prev,
                            autoDecompressDmg: e.target.checked,
                          }))
                        }
                        className={`mt-0.5 rounded ${theme.checkboxAccent}`}
                      />
                      <span>Descompressão automática de ficheiros .DMG (Apple UDIF / zlib)</span>
                    </label>

                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Relê os blocos iniciais gravados na pen USB e valida o hash SHA-256 para garantir gravação sem erros."
                    >
                      <input
                        type="checkbox"
                        checked={macOptions.verifyWrite}
                        onChange={(e) =>
                          setMacOptions((prev) => ({ ...prev, verifyWrite: e.target.checked }))
                        }
                        className={`mt-0.5 rounded ${theme.checkboxAccent}`}
                      />
                      <span>Verificar integridade dos dados após gravação (SHA-256)</span>
                    </label>

                    {macOptions.writeMode === 'extract' && (
                      <label
                        className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                        title="Cria uma partição EFI System Partition (200 MB FAT32) antes da partição de dados para arranque UEFI/OpenCore."
                      >
                        <input
                          type="checkbox"
                          checked={macOptions.createEfiPartition}
                          onChange={(e) =>
                            setMacOptions((prev) => ({
                              ...prev,
                              createEfiPartition: e.target.checked,
                            }))
                          }
                          className={`mt-0.5 rounded ${theme.checkboxAccent}`}
                        />
                        <span>Criar partição EFI (FAT32, 200 MB) compatível com OpenCore/Clover</span>
                      </label>
                    )}

                    <div className="space-y-2 pt-1 border-t border-gray-100 dark:border-gray-800">
                      <label
                        className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                        title="Após gravar a imagem macOS, monta a partição EFI (ESP) da USB e copia automaticamente a pasta EFI escolhida."
                      >
                        <input
                          type="checkbox"
                          checked={macOptions.injectEfi}
                          onChange={(e) =>
                            setMacOptions((prev) => ({ ...prev, injectEfi: e.target.checked }))
                          }
                          className={`mt-0.5 rounded ${theme.checkboxAccent}`}
                        />
                        <span>Injetar pasta EFI personalizada (OpenCore / Clover) na partição ESP</span>
                      </label>

                      {macOptions.injectEfi && (
                        <div className="flex items-center gap-2 pl-5">
                          <div
                            className="flex-1 truncate text-[11px] px-2.5 py-1.5 rounded border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-[#0f172a] text-gray-600 dark:text-gray-300"
                            title={macOptions.efiFolderPath}
                          >
                            {macOptions.efiFolderPath || 'Nenhuma pasta EFI selecionada...'}
                          </div>
                          <button
                            type="button"
                            onClick={selectEfiFolderElectron}
                            className="px-2.5 py-1.5 text-[11px] font-bold bg-purple-600 hover:bg-purple-700 text-white rounded flex items-center gap-1 shrink-0"
                          >
                            <FolderOpen size={13} /> Pasta
                          </button>
                        </div>
                      )}
                    </div>
                  </div>
                ) : (
                  <div className="flex-1 space-y-2.5 text-[12px] text-gray-800 dark:text-gray-200">
                    <p className="font-semibold text-gray-900 dark:text-gray-100 mb-2">
                      Personalizar instalação do Windows?
                    </p>

                    {/* 1. Bypass 4GB RAM, Secure Boot, TPM 2.0 */}
                    <label
                      className={`flex items-start gap-2 select-none leading-snug ${
                        winOptions.bypassWin11Onboarding
                          ? 'opacity-50 cursor-not-allowed'
                          : 'cursor-pointer'
                      }`}
                      title={
                        winOptions.bypassWin11Onboarding
                          ? 'Desativado automaticamente enquanto "Bypass Windows 11 onboarding" estiver ativo (já incluído no autounattend.xml).'
                          : 'Adiciona chaves LabConfig (BypassTPMCheck, BypassSecureBootCheck, BypassRAMCheck, BypassStorageCheck, BypassCPUCheck) na instalação.'
                      }
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.bypassHardware}
                        disabled={winOptions.bypassWin11Onboarding}
                        onChange={(e) =>
                          setWinOptions((prev) => ({ ...prev, bypassHardware: e.target.checked }))
                        }
                        className="mt-0.5 accent-blue-600 rounded disabled:cursor-not-allowed"
                      />
                      <span>
                        Remover o requisito de 4 GB ou mais de RAM, Arranque Seguro e TPM 2.0
                      </span>
                    </label>

                    {/* 2. Bypass Microsoft Online Account */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Ativa BypassNRO e oculta o ecrã obrigatório de conta Microsoft online durante a configuração inicial (OOBE)."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.bypassNRO}
                        onChange={(e) =>
                          setWinOptions((prev) => ({ ...prev, bypassNRO: e.target.checked }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>Remover o requisito de uma conta Microsoft online</span>
                    </label>

                    {/* 3. Create local account */}
                    <div
                      className={`flex items-center gap-2 flex-wrap leading-snug ${
                        winOptions.bypassWin11Onboarding ? 'opacity-50' : ''
                      }`}
                      title={
                        winOptions.bypassWin11Onboarding
                          ? 'Desativado automaticamente enquanto "Bypass Windows 11 onboarding" estiver ativo (cria contas Admin/User automaticamente).'
                          : 'Cria automaticamente uma conta local de administrador sem palavra-passe e sem expiração.'
                      }
                    >
                      <label
                        className={`flex items-center gap-2 select-none ${
                          winOptions.bypassWin11Onboarding ? 'cursor-not-allowed' : 'cursor-pointer'
                        }`}
                      >
                        <input
                          type="checkbox"
                          checked={winOptions.createLocalAccount}
                          disabled={winOptions.bypassWin11Onboarding}
                          onChange={(e) =>
                            setWinOptions((prev) => ({
                              ...prev,
                              createLocalAccount: e.target.checked,
                            }))
                          }
                          className="accent-blue-600 rounded disabled:cursor-not-allowed"
                        />
                        <span>Criar uma conta local com o nome de utilizador:</span>
                      </label>
                      <input
                        type="text"
                        value={winOptions.localUsername}
                        onChange={(e) =>
                          setWinOptions((prev) => ({ ...prev, localUsername: e.target.value }))
                        }
                        disabled={
                          winOptions.bypassWin11Onboarding || !winOptions.createLocalAccount
                        }
                        placeholder="Utilizador"
                        maxLength={20}
                        className="w-32 px-2 py-0.5 text-xs bg-white dark:bg-[#334155] border border-gray-300 dark:border-gray-600 rounded focus:outline-none focus:ring-1 focus:ring-blue-500 disabled:opacity-50"
                      />
                    </div>

                    {/* 4. Copy regional settings */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Copiar as definições regionais deste computador (teclado, fuso horário, moeda), em vez de solicitar a confirmação do utilizador."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.copyRegionalSettings}
                        onChange={(e) =>
                          setWinOptions((prev) => ({
                            ...prev,
                            copyRegionalSettings: e.target.checked,
                          }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>Definir as opções regionais com os mesmos valores deste utilizador</span>
                    </label>

                    {/* 5. Disable data collection */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Suprime as perguntas sobre privacidade no OOBE (ProtectYourPC=3) e desativa telemetria via política."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.disableDataCollection}
                        onChange={(e) =>
                          setWinOptions((prev) => ({
                            ...prev,
                            disableDataCollection: e.target.checked,
                          }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>
                        Desativar a recolha de dados (suprime as perguntas sobre privacidade)
                      </span>
                    </label>

                    {/* 6. Disable automatic BitLocker encryption */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Define PreventDeviceEncryption=1 para impedir que o Windows encripte automaticamente o disco com BitLocker."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.disableBitLocker}
                        onChange={(e) =>
                          setWinOptions((prev) => ({
                            ...prev,
                            disableBitLocker: e.target.checked,
                          }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>Desativar a encriptação automática BitLocker</span>
                    </label>

                    {/* 7. QoL improvements */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Desativa políticas e instalações forçadas do Copilot, OneDrive, novo Outlook, DevHome, widgets e sugestões no Windows."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.qolImprovements}
                        onChange={(e) =>
                          setWinOptions((prev) => ({
                            ...prev,
                            qolImprovements: e.target.checked,
                          }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>
                        Melhorias na QoL (não forçar o Copilot, o OneDrive, o Outlook, etc.)
                      </span>
                    </label>

                    {/* 8. Windows UEFI CA 2023 signed bootloaders */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Substitui os carregadores EFI pelos ficheiros assinados com 'Windows UEFI CA 2023' (bootmgfw_EX.efi), caso estejam disponíveis na imagem."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.useUefiCa2023}
                        onChange={(e) =>
                          setWinOptions((prev) => ({
                            ...prev,
                            useUefiCa2023: e.target.checked,
                          }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>
                        Utilizar carregadores de arranque assinados pelo &apos;Windows UEFI CA
                        2023&apos; (requer um sistema de destino compatível)
                      </span>
                    </label>

                    {/* 9. Apply SkuSiPolicy.p7b (KB5042562) */}
                    <label
                      className="flex items-start gap-2 cursor-pointer select-none leading-snug"
                      title="Aplica o ficheiro de política de integridade SkuSiPolicy.p7b (KB5042562 / mitigação BlackLotus) na partição EFI e na instalação do Windows."
                    >
                      <input
                        type="checkbox"
                        checked={winOptions.applySkuSiPolicy}
                        onChange={(e) =>
                          setWinOptions((prev) => ({
                            ...prev,
                            applySkuSiPolicy: e.target.checked,
                          }))
                        }
                        className="mt-0.5 accent-blue-600 rounded"
                      />
                      <span>Aplicar o ficheiro SkuSiPolicy.p7b na instalação (ver KB5042562)</span>
                    </label>

                    {/* 10. Bypass Windows 11 onboarding (autounattend.xml completo na raiz da USB) */}
                    <div className="pt-2 mt-1 border-t border-gray-100 dark:border-gray-800">
                      <label
                        className="flex items-start gap-2 cursor-pointer select-none leading-snug font-semibold text-blue-700 dark:text-blue-300"
                        title="Cria o ficheiro autounattend.xml completo na raiz da unidade USB (bypass TPM/RAM/Secure Boot, BypassNRO, contas Admin/User, AutoLogon, pt-PT e remoção de bloatware). Desativa automaticamente as opções de requisitos de hardware e conta local."
                      >
                        <input
                          type="checkbox"
                          checked={winOptions.bypassWin11Onboarding}
                          onChange={(e) => {
                            const checked = e.target.checked;
                            setWinOptions((prev) => ({
                              ...prev,
                              bypassWin11Onboarding: checked,
                              ...(checked
                                ? {
                                    bypassHardware: false,
                                    createLocalAccount: false,
                                  }
                                : {}),
                            }));
                          }}
                          className="mt-0.5 accent-blue-600 rounded"
                        />
                        <span>Bypass Windows 11 onboarding</span>
                      </label>
                    </div>
                  </div>
                )}
              </div>

              {/* Modal Footer */}
              <div className="flex items-center justify-end gap-2 px-4 py-3 bg-gray-50 dark:bg-[#0f172a] border-t border-gray-200 dark:border-gray-800">
                <button
                  type="button"
                  onClick={() => {
                    if (modalMode === 'burn') {
                      confirmAndBurn();
                    } else {
                      setShowOptionsModal(false);
                    }
                  }}
                  className={`px-6 py-1.5 text-xs font-bold text-white rounded-md shadow-sm transition-all ${theme.primaryBtn}`}
                >
                  OK
                </button>
                <button
                  type="button"
                  onClick={() => setShowOptionsModal(false)}
                  className="px-5 py-1.5 text-xs font-semibold bg-white dark:bg-[#334155] hover:bg-gray-100 dark:hover:bg-[#475569] text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-md transition-all"
                >
                  Cancelar
                </button>
              </div>
            </motion.div>
          </motion.div>
        )}
      </AnimatePresence>
    </div>
  );
}
