import { createRoot } from 'react-dom/client';
import React from 'react';
import Heatwave from './Heatwave.jsx';

function init(container, options = {}) {
  if (!container) return { destroy() {} };
  container.classList.add('heatwave-host');
  const mount = document.createElement('div');
  mount.style.width = '100%';
  mount.style.height = '100%';
  mount.style.position = 'absolute';
  mount.style.inset = '0';
  container.innerHTML = '';
  container.appendChild(mount);
  const root = createRoot(mount);
  root.render(React.createElement(Heatwave, {
    colors: ['#007aff', '#5ac8fa', '#34c759', '#64d2ff', '#ff9500'],
    backgroundColor: '#ffffff',
    source: 'bottom',
    spacing: 1,
    spread: 1,
    heat: 1,
    speed: 1,
    mouseInteraction: true,
    clickWave: true,
    tilt: 0,
    stretch: 1,
    sharpness: 1,
    fill: 0.3,
    haze: 0.2,
    shimmer: 0,
    grain: 0.15,
    fade: 0,
    opacity: 1,
    intro: true,
    mouseStrength: 1,
    ...options
  }));
  return {
    destroy() {
      try { root.unmount(); } catch (_) {}
      container.innerHTML = '';
    }
  };
}

if (typeof window !== 'undefined') {
  window.Heatwave = { init };
}

export { init };
