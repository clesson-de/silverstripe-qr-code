export type Format = 'png' | 'svg';
export type Level = 'L' | 'M' | 'Q' | 'H';
export type Field = 'url' | 'format' | 'size' | 'foreground' | 'background' | 'level' | 'logo';
export type Values = {
  url: string;
  format: Format;
  size: string;
  foreground: string;
  background: string;
  level: Level;
};
export type Config = {
  generateUrl: string;
  token: { name: string; value: string };
  defaults: Omit<Values, 'size'> & { size: number };
  limits: { minSize: number; maxSize: number; maxUrlBytes: number; maxLogoBytes: number; maxLogoDimension: number };
  fields: Record<Field, string>;
  formats: Record<Format, string>;
  levels: Record<Level, string>;
  labels: Record<'generate' | 'generating' | 'download' | 'preview' | 'removeLogo' | 'scanHint' | 'logoHint' | 'sizeHint' | 'colorHint' | 'privacyHint', string>;
  errors: Record<'INPUT' | 'URL' | 'SIZE' | 'COLOR' | 'CONTRAST' | 'CAPACITY' | 'DENSITY' | 'LOGO_LEVEL' | 'UPLOAD' | 'LOGO_SIZE' | 'LOGO_TYPE' | 'METHOD' | 'CSRF' | 'SERVER' | 'NETWORK' | 'RESPONSE', string>;
};
export type ApiError = { code: string; message: string; field: string | null };

const fieldKeys: Field[] = ['url', 'format', 'size', 'foreground', 'background', 'level', 'logo'];
const labelKeys = ['generate', 'generating', 'download', 'preview', 'removeLogo', 'scanHint', 'logoHint', 'sizeHint', 'colorHint', 'privacyHint'];
const errorKeys = ['INPUT', 'URL', 'SIZE', 'COLOR', 'CONTRAST', 'CAPACITY', 'DENSITY', 'LOGO_LEVEL', 'UPLOAD', 'LOGO_SIZE', 'LOGO_TYPE', 'METHOD', 'CSRF', 'SERVER', 'NETWORK', 'RESPONSE'];

function record(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function strings(value: unknown, keys: string[]): boolean {
  return record(value) && keys.every(key => typeof value[key] === 'string');
}

export function isFormat(value: string): value is Format {
  return value === 'png' || value === 'svg';
}

export function isLevel(value: string): value is Level {
  return ['L', 'M', 'Q', 'H'].includes(value);
}

function isConfig(value: unknown): value is Config {
  if (!record(value) || !record(value.defaults) || !record(value.limits)) return false;
  const defaults = value.defaults;
  const limits = value.limits;
  return typeof value.generateUrl === 'string'
    && strings(value.token, ['name', 'value'])
    && strings(defaults, ['url', 'format', 'foreground', 'background', 'level'])
    && typeof defaults.format === 'string' && isFormat(defaults.format)
    && typeof defaults.level === 'string' && isLevel(defaults.level)
    && typeof defaults.size === 'number' && Number.isInteger(defaults.size)
    && ['minSize', 'maxSize', 'maxUrlBytes', 'maxLogoBytes', 'maxLogoDimension']
      .every(key => typeof limits[key] === 'number' && Number.isFinite(limits[key]))
    && strings(value.fields, fieldKeys) && strings(value.formats, ['png', 'svg'])
    && strings(value.levels, ['L', 'M', 'Q', 'H']) && strings(value.labels, labelKeys)
    && strings(value.errors, errorKeys);
}

export async function loadConfig(url: string, signal: AbortSignal): Promise<Config> {
  if (new URL(url, window.location.href).origin !== window.location.origin) throw new Error('CONFIG_ORIGIN');
  const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal });
  const data: unknown = await response.json();
  if (!response.ok || !isConfig(data)) throw new Error('CONFIG_RESPONSE');
  if (new URL(data.generateUrl, window.location.href).origin !== window.location.origin) throw new Error('GENERATE_ORIGIN');
  return data;
}

const pageConfigurations = new Map<string, Promise<Config>>();

export function pageConfig(url: string): Promise<Config> {
  const existing = pageConfigurations.get(url);
  if (existing) return existing;
  // One bootstrap establishes one anonymous session even when many roots mount at once.
  const promise = loadConfig(url, new AbortController().signal).catch(error => {
    pageConfigurations.delete(url);
    throw error;
  });
  pageConfigurations.set(url, promise);
  return promise;
}

export function apiError(value: unknown): ApiError | null {
  if (!record(value) || !record(value.error)) return null;
  const error = value.error;
  if (typeof error.code !== 'string' || typeof error.message !== 'string'
    || (error.field !== null && typeof error.field !== 'string')) return null;
  return { code: error.code, message: error.message, field: error.field };
}
