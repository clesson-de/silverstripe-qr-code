import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { TextEncoder } from 'node:util';
import { App } from '../../client/frontend/src/App';
import { loadConfig, pageConfig, type Config } from '../../client/frontend/src/api';

const config: Config = {
  generateUrl: '/qr-code/generate',
  token: { name: 'SecurityID', value: 'test-token' },
  defaults: { url: '', size: 512, format: 'png', foreground: '#000000', background: '#ffffff', level: 'M' },
  limits: { minSize: 256, maxSize: 2048, maxUrlBytes: 2048, maxLogoBytes: 2097152, maxLogoDimension: 2048 },
  fields: { url: 'URL', size: 'Size', format: 'Format', foreground: 'Foreground', background: 'Background', level: 'Level', logo: 'Logo' },
  formats: { png: 'PNG', svg: 'SVG' },
  levels: { L: 'L', M: 'M', Q: 'Q', H: 'H' },
  labels: {
    generate: 'Generate', generating: 'Generating', download: 'Download', preview: 'Preview',
    removeLogo: 'Remove logo', scanHint: 'Scan-test', logoHint: 'PNG/JPEG only', sizeHint: 'Size hint',
    colorHint: 'Contrast hint', privacyHint: 'No permanent storage'
  },
  errors: {
    INPUT: 'Input error', URL: 'URL error', SIZE: 'Size error', COLOR: 'Color error',
    CONTRAST: 'Contrast error', CAPACITY: 'Capacity error', DENSITY: 'Density error',
    LOGO_LEVEL: 'Logo level error', UPLOAD: 'Upload error', LOGO_SIZE: 'Logo size error',
    LOGO_TYPE: 'Logo type error', METHOD: 'Method error', CSRF: 'CSRF error',
    SERVER: 'Server error', NETWORK: 'Network error', RESPONSE: 'Response error'
  }
};

function imageResponse(format = 'png') {
  return {
    ok: true, headers: new Headers({ 'Content-Type': format === 'png' ? 'image/png' : 'image/svg+xml' }),
    blob: async () => new Blob(['image'], { type: format === 'png' ? 'image/png' : 'image/svg+xml' })
  };
}

function url(value = 'https://example.org/') {
  fireEvent.change(screen.getByLabelText('URL'), { target: { value } });
}

beforeEach(() => {
  vi.stubGlobal('TextEncoder', TextEncoder);
  URL.createObjectURL = vi.fn(() => 'blob:qr-test');
  URL.revokeObjectURL = vi.fn();
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('QR form lifecycle', () => {
  it('generates only on submit and downloads the exact previewed format', async () => {
    const fetch = vi.fn().mockResolvedValue(imageResponse('svg'));
    vi.stubGlobal('fetch', fetch);
    render(<App config={config} />);
    url();
    fireEvent.change(screen.getByLabelText('Format'), { target: { value: 'svg' } });
    expect(fetch).not.toHaveBeenCalled();
    fireEvent.click(screen.getByText('Generate'));
    const download = await screen.findByRole('link', { name: 'Download' });
    expect(download.getAttribute('href')).toBe(screen.getByAltText('Preview').getAttribute('src'));
    expect(download.getAttribute('download')).toBe('qr-code.svg');
    const options = fetch.mock.calls[0][1];
    expect(options.body.get('format')).toBe('svg');
    expect(options.body.get('SecurityID')).toBe('test-token');
    expect(options.credentials).toBe('same-origin');
  });

  it('invalidates and revokes downloads on every setting change', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(imageResponse()));
    const rendered = render(<App config={config} />);
    url();
    fireEvent.click(screen.getByText('Generate'));
    await screen.findByRole('link', { name: 'Download' });
    fireEvent.change(screen.getByLabelText('Background'), { target: { value: '#eeeeee' } });
    expect(screen.queryByRole('link', { name: 'Download' })).toBeNull();
    expect((screen.getByRole('button', { name: 'Download' }) as HTMLButtonElement).disabled).toBe(true);
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:qr-test');
    fireEvent.click(screen.getByText('Generate'));
    await screen.findByRole('link', { name: 'Download' });
    rendered.unmount();
    expect(URL.revokeObjectURL).toHaveBeenCalledTimes(2);
  });

  it('enforces H for uploaded logos and resets the file input on removal', () => {
    render(<App config={config} />);
    const file = new File(['png'], 'logo.png', { type: 'image/png' });
    const input = screen.getByLabelText('Logo') as HTMLInputElement;
    fireEvent.change(input, { target: { files: [file] } });
    const level = screen.getByLabelText('Level') as HTMLSelectElement;
    expect(level.value).toBe('H');
    expect(level.disabled).toBe(true);
    fireEvent.click(screen.getByText('Remove logo'));
    expect(level.disabled).toBe(false);
    expect(input.value).toBe('');
  });

  it('rejects oversized and non-raster logos with explicit messages', () => {
    render(<App config={config} />);
    const input = screen.getByLabelText('Logo');
    fireEvent.change(input, { target: { files: [new File(['svg'], 'logo.svg', { type: 'image/svg+xml' })] } });
    expect(screen.getByRole('alert').textContent).toBe('Logo type error');
    fireEvent.change(input, { target: { files: [new File([new Uint8Array(2097153)], 'logo.png', { type: 'image/png' })] } });
    expect(screen.getByRole('alert').textContent).toBe('Logo size error');
  });

  it('ignores an obsolete response even when the transport ignores abort', async () => {
    let resolve: (response: ReturnType<typeof imageResponse>) => void = () => {};
    const fetch = vi.fn(() => new Promise<ReturnType<typeof imageResponse>>(done => { resolve = done; }));
    vi.stubGlobal('fetch', fetch);
    render(<App config={config} />);
    url();
    fireEvent.click(screen.getByText('Generate'));
    url('https://example.org/changed');
    expect(fetch.mock.calls[0][1].signal.aborted).toBe(true);
    resolve(imageResponse());
    await waitFor(() => expect(screen.queryByRole('link', { name: 'Download' })).toBeNull());
    expect(URL.createObjectURL).not.toHaveBeenCalled();
  });

  it('shows structured backend errors and proxy or network failures', async () => {
    const fetch = vi.fn()
      .mockResolvedValueOnce({ ok: false, json: async () => ({ error: { code: 'CONTRAST', message: 'Contrast error', field: 'foreground' } }) })
      .mockResolvedValueOnce({ ok: false, json: async () => { throw new Error('HTML proxy response'); } })
      .mockRejectedValueOnce(new Error('Offline'));
    vi.stubGlobal('fetch', fetch);
    render(<App config={config} />);
    url();
    fireEvent.click(screen.getByText('Generate'));
    expect((await screen.findByRole('alert')).textContent).toBe('Contrast error');
    fireEvent.click(screen.getByText('Generate'));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('Response error'));
    fireEvent.click(screen.getByText('Generate'));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('Network error'));
  });

  it('keeps multiple instances independent with unique labels', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(imageResponse()));
    const first = render(<App config={config} />);
    const second = render(<App config={config} />);
    const firstUrl = within(first.container).getByLabelText('URL') as HTMLInputElement;
    const secondUrl = within(second.container).getByLabelText('URL') as HTMLInputElement;
    expect(firstUrl.id).not.toBe(secondUrl.id);
    fireEvent.change(firstUrl, { target: { value: 'https://example.org/first' } });
    fireEvent.click(within(first.container).getByText('Generate'));
    await within(first.container).findByRole('link', { name: 'Download' });
    expect(secondUrl.value).toBe('');
    expect(within(second.container).queryByRole('link', { name: 'Download' })).toBeNull();
  });

  it('rejects malformed or cross-origin bootstrap data', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => ({ token: 'broken' }) }));
    await expect(loadConfig('/qr-code/config', new AbortController().signal)).rejects.toThrow('CONFIG_RESPONSE');
    await expect(loadConfig('https://outside.example/config', new AbortController().signal)).rejects.toThrow('CONFIG_ORIGIN');
  });

  it('shares one anonymous bootstrap across concurrent roots without sharing form state', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => config });
    vi.stubGlobal('fetch', fetch);
    const [first, second] = await Promise.all([pageConfig('/qr-code/config?concurrent'), pageConfig('/qr-code/config?concurrent')]);
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(first).toBe(second);
  });
});
