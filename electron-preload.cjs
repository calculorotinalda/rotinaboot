'use strict';

const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('electronAPI', {
  /** Informação da plataforma */
  platform: process.platform,

  /** Informação do sistema (utilizador atual, versão da app, edição windows/macos) */
  getSystemInfo: () => ipcRenderer.invoke('get-system-info'),

  /** Lista as drives USB disponíveis no sistema */
  listDrives: () => ipcRenderer.invoke('list-drives'),

  /** Abre diálogo de seleção de ficheiro de imagem (.iso / .dmg) e retorna o caminho */
  selectIso: () => ipcRenderer.invoke('select-iso'),

  /** Abre diálogo de seleção de pasta EFI (OpenCore / Clover) */
  selectEfiFolder: () => ipcRenderer.invoke('select-efi-folder'),

  /** Inspeciona uma imagem macOS (.dmg / .iso) e devolve formato e tamanho real */
  inspectMacosImage: (imagePath) => ipcRenderer.invoke('inspect-macos-image', imagePath),

  /** Inicia a formatação e gravação da imagem na drive USB */
  formatAndBurn: (opts) => ipcRenderer.send('format-and-burn', opts),

  /** Cancela a operação em curso */
  cancelBurn: () => ipcRenderer.send('cancel-burn'),

  /** Regista callback para receber progresso em tempo real */
  onProgress: (callback) => {
    ipcRenderer.on('burn-progress', (_event, data) => callback(data));
  },

  /** Remove o callback de progresso */
  offProgress: () => {
    ipcRenderer.removeAllListeners('burn-progress');
  },
});
