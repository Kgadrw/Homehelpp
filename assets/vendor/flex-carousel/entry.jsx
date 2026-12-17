import { createRoot } from 'react-dom/client';
import React from 'react';
import FlexCarousel from './FlexCarousel.jsx';

function init(container, options = {}) {
  if (!container) return { destroy() {} };
  container.classList.add('flex-carousel-host');
  const mount = document.createElement('div');
  mount.style.width = '100%';
  mount.style.height = '100%';
  mount.style.position = 'relative';
  container.innerHTML = '';
  container.appendChild(mount);
  const root = createRoot(mount);
  root.render(React.createElement(FlexCarousel, options));
  return {
    destroy() {
      try { root.unmount(); } catch (_) {}
      container.innerHTML = '';
    }
  };
}

if (typeof window !== 'undefined') {
  window.FlexCarousel = { init };
}

export { init };
