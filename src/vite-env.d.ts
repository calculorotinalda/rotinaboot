/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_APP_EDITION?: 'windows' | 'macos';
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
