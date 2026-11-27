import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { apiError, isFormat, isLevel, type Config, type Values } from './api';

type Preview = { url: string; format: Values['format'] };
type Failure = { message: string; field?: string | null };

export function App({ config }: { config: Config }) {
  const [values, setValues] = useState<Values>({ ...config.defaults, size: String(config.defaults.size) });
  const [logo, setLogo] = useState<File | null>(null);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);
  const revision = useRef(0);
  const pending = useRef<AbortController | null>(null);
  const blobUrl = useRef<string | null>(null);
  const fileInput = useRef<HTMLInputElement>(null);
  const id = useId();

  function discardPreview() {
    if (blobUrl.current) URL.revokeObjectURL(blobUrl.current);
    blobUrl.current = null;
    setPreview(null);
  }

  function invalidate() {
    revision.current += 1;
    pending.current?.abort();
    pending.current = null;
    setBusy(false);
    setFailure(null);
    discardPreview();
  }

  useEffect(() => () => {
    revision.current += 1;
    pending.current?.abort();
    if (blobUrl.current) URL.revokeObjectURL(blobUrl.current);
  }, []);

  function change(field: keyof Values, value: string) {
    invalidate();
    if (field === 'format') {
      if (isFormat(value)) setValues(current => ({ ...current, format: value }));
    } else if (field === 'level') {
      if (isLevel(value)) setValues(current => ({ ...current, level: value }));
    } else {
      setValues(current => ({ ...current, [field]: value }));
    }
  }

  function selectLogo(file: File | null) {
    invalidate();
    setLogo(null);
    if (file && file.size > config.limits.maxLogoBytes) {
      setFailure({ message: config.errors.LOGO_SIZE, field: 'logo' });
      if (fileInput.current) fileInput.current.value = '';
      return;
    }
    if (file && !['image/png', 'image/jpeg'].includes(file.type)) {
      setFailure({ message: config.errors.LOGO_TYPE, field: 'logo' });
      if (fileInput.current) fileInput.current.value = '';
      return;
    }
    setLogo(file);
    if (file) setValues(current => ({ ...current, level: 'H' }));
    if (!file && fileInput.current) fileInput.current.value = '';
  }

  function validation(): Failure | null {
    if (new TextEncoder().encode(values.url.trim()).length > config.limits.maxUrlBytes) {
      return { message: config.errors.URL, field: 'url' };
    }
    if (!/^[0-9]{3,4}$/.test(values.size) || Number(values.size) < config.limits.minSize
      || Number(values.size) > config.limits.maxSize) {
      return { message: config.errors.SIZE, field: 'size' };
    }
    return null;
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    invalidate();
    const invalid = validation();
    if (invalid) { setFailure(invalid); return; }
    const currentRevision = revision.current;
    const controller = new AbortController();
    pending.current = controller;
    setBusy(true);
    const body = new FormData();
    Object.entries(values).forEach(([key, value]) => body.append(key, value));
    body.append(config.token.name, config.token.value);
    if (logo) body.append('logo', logo);
    try {
      await generate(body, currentRevision, controller.signal);
    } catch {
      if (revision.current === currentRevision && !controller.signal.aborted) {
        setFailure({ message: config.errors.NETWORK });
      }
    } finally {
      if (revision.current === currentRevision) {
        pending.current = null;
        setBusy(false);
      }
    }
  }

  async function generate(body: FormData, currentRevision: number, signal: AbortSignal) {
    const format = values.format;
    const response = await fetch(config.generateUrl, { method: 'POST', body, credentials: 'same-origin', cache: 'no-store', signal });
    if (!response.ok) {
      let error = null;
      try { error = apiError(await response.json()); } catch { /* Non-JSON proxy errors use the localized response error. */ }
      if (revision.current === currentRevision) {
        setFailure(error ? { message: error.message, field: error.field } : { message: config.errors.RESPONSE });
      }
      return;
    }
    const expectedMime = format === 'png' ? 'image/png' : 'image/svg+xml';
    if (response.headers.get('Content-Type')?.split(';')[0].trim() !== expectedMime) {
      if (revision.current === currentRevision) setFailure({ message: config.errors.RESPONSE });
      return;
    }
    const blob = await response.blob();
    if (revision.current !== currentRevision || signal.aborted) return;
    if (!blob.size) { setFailure({ message: config.errors.RESPONSE }); return; }
    const url = URL.createObjectURL(blob);
    blobUrl.current = url;
    setPreview({ url, format });
  }

  const errorId = `${id}-error`;
  function input(field: 'url' | 'size' | 'foreground' | 'background', type: string, hint?: string) {
    const hintId = `${id}-${field}-hint`;
    const invalid = failure?.field === field;
    return <div className="qr-code-app__field">
      <label htmlFor={`${id}-${field}`}>{config.fields[field]}</label>
      <input id={`${id}-${field}`} name={field} type={type} value={values[field]} required
        min={field === 'size' ? config.limits.minSize : undefined}
        max={field === 'size' ? config.limits.maxSize : undefined}
        step={field === 'size' ? 1 : undefined}
        aria-invalid={invalid || undefined} aria-describedby={[hint ? hintId : '', invalid ? errorId : ''].filter(Boolean).join(' ') || undefined}
        onChange={event => change(field, event.target.value)} />
      {hint && <small id={hintId}>{hint}</small>}
    </div>;
  }

  return <div className="qr-code-app__content">
    <p>{config.labels.privacyHint}</p>
    <form onSubmit={submit} aria-busy={busy}>
      {input('url', 'url')}
      <div className="qr-code-app__grid">
        {input('size', 'number', config.labels.sizeHint)}
        <div className="qr-code-app__field">
          <label htmlFor={`${id}-format`}>{config.fields.format}</label>
          <select id={`${id}-format`} value={values.format} onChange={event => change('format', event.target.value)}>
            {Object.entries(config.formats).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        {input('foreground', 'color', config.labels.colorHint)}
        {input('background', 'color')}
      </div>
      <div className="qr-code-app__field">
        <label htmlFor={`${id}-logo`}>{config.fields.logo}</label>
        <input ref={fileInput} id={`${id}-logo`} type="file" accept="image/png,image/jpeg"
          aria-describedby={`${id}-logo-hint${failure?.field === 'logo' ? ` ${errorId}` : ''}`}
          aria-invalid={failure?.field === 'logo' || undefined}
          onChange={event => selectLogo(event.target.files?.[0] ?? null)} />
        <small id={`${id}-logo-hint`}>{config.labels.logoHint}</small>
        {logo && <button type="button" onClick={() => selectLogo(null)}>{config.labels.removeLogo}</button>}
      </div>
      <div className="qr-code-app__field">
        <label htmlFor={`${id}-level`}>{config.fields.level}</label>
        <select id={`${id}-level`} value={values.level} disabled={logo !== null}
          aria-describedby={logo ? `${id}-logo-hint` : undefined}
          onChange={event => change('level', event.target.value)}>
          {Object.entries(config.levels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </div>
      {failure && <p id={errorId} role="alert" className="qr-code-app__error">{failure.message}</p>}
      <button type="submit" disabled={busy}>{busy ? config.labels.generating : config.labels.generate}</button>
    </form>
    <div className="qr-code-app__result" aria-live="polite">
      {preview && <img className="qr-code-app__preview" src={preview.url} alt={config.labels.preview} />}
      {preview
        ? <a className="qr-code-app__download" href={preview.url} download={`qr-code.${preview.format}`}>{config.labels.download}</a>
        : <button type="button" disabled>{config.labels.download}</button>}
    </div>
    <p className="qr-code-app__hint">{config.labels.scanHint}</p>
  </div>;
}
