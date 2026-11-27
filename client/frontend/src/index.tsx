import { createRoot, type Root } from 'react-dom/client';
import { App } from './App';
import { pageConfig } from './api';

const mounts = new Map<HTMLElement, { root: Root; controller: AbortController }>();
let mountSequence = 0;

function showLoadError(element: HTMLElement) {
  const message = document.createElement('p');
  message.setAttribute('role', 'alert');
  message.textContent = element.dataset.loadError ?? '';
  element.replaceChildren(message);
}

export function mountApps(container: ParentNode = document) {
  container.querySelectorAll<HTMLElement>('[data-qr-code-app]').forEach(element => {
    if (mounts.has(element)) return;
    const url = element.dataset.configUrl;
    if (!url) { showLoadError(element); return; }
    const controller = new AbortController();
    const root = createRoot(element, { identifierPrefix: `qr-${mountSequence++}-` });
    mounts.set(element, { root, controller });
    pageConfig(url).then(config => {
      if (!controller.signal.aborted) root.render(<App config={config} />);
    }).catch(() => {
      if (!controller.signal.aborted) {
        root.unmount();
        mounts.delete(element);
        showLoadError(element);
      }
    });
  });
}

function removeDetached() {
  mounts.forEach(({ root, controller }, element) => {
    if (!element.isConnected) {
      controller.abort();
      root.unmount();
      mounts.delete(element);
    }
  });
}

function start() {
  mountApps();
  const observer = new MutationObserver(records => {
    removeDetached();
    records.forEach(record => record.addedNodes.forEach(node => {
      if (node instanceof HTMLElement && (node.matches('[data-qr-code-app]') || !node.closest('[data-qr-code-app]'))) {
        mountApps(node.parentNode ?? node);
      }
    }));
  });
  observer.observe(document.body, { childList: true, subtree: true });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
else start();
