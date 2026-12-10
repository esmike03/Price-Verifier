import {cancelRender, continueRender, delayRender, staticFile} from 'remotion';

// Fonts ship in public/fonts (variable woff2, SIL Open Font License) so that
// rendering never depends on the network.
const loadLocalFont = (family: string, file: string) => {
  if (typeof document === 'undefined') return family;
  const handle = delayRender(`Loading font ${family}`);
  const face = new FontFace(family, `url('${staticFile(`fonts/${file}`)}') format('woff2')`, {
    weight: '100 900',
  });
  face
    .load()
    .then(() => {
      document.fonts.add(face);
      continueRender(handle);
    })
    .catch((err) => cancelRender(err));
  return family;
};

export const font = {
  display: loadLocalFont('Sora', 'Sora.woff2'),
  body: loadLocalFont('Inter', 'Inter-latin.woff2'),
  mono: loadLocalFont('JetBrains Mono', 'JetBrainsMono.woff2'),
};

export const color = {
  bg: '#f5f7fa',
  panel: '#ffffff',
  panelBorder: 'rgba(20,39,65,0.12)',
  text: '#142741',
  muted: '#627086',
  faint: '#94a1b2',
  cyan: '#0d9dba',
  violet: '#3559a7',
  blue: '#245bea',
  navy: '#10243d',
  ice: '#e8effb',
  lime: '#ccf47b',
  portalBlue: '#1766a6',
  yellow: '#fde047',
  red: '#ef4444',
  green: '#059669',
  // Bright green of the scanner's "good read" light.
  led: '#00e676',
};

export const shadow = {
  card: '0 12px 30px rgba(20,39,65,0.06)',
  lifted: '0 30px 70px rgba(20,39,65,0.16)',
};
