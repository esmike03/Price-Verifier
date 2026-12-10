import {bundle} from '@remotion/bundler';
import {openBrowser, renderStill, selectComposition} from '@remotion/renderer';
import {mkdir, writeFile} from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const output = path.join(root, 'out', 'design-preview');
const frames = [
  ['01-opening', 90],
  ['02-scanning', 222],
  ['03-price', 258],
  ['04-promo', 320],
  ['05-bundle', 386],
  ['06-special-price', 450],
  ['07-capabilities', 550],
  ['08-portal-media', 634],
  ['09-portal-catalog', 694],
  ['10-portal-promos', 754],
  ['11-portal-design', 814],
  ['12-portal-update', 874],
  ['13-network', 998],
  ['14-setup', 1116],
  ['15-closing', 1218],
  ['16-brand', 1350],
];

await mkdir(output, {recursive: true});
const serveUrl = await bundle({entryPoint: path.join(root, 'src', 'index.ts')});
const browser = await openBrowser('chrome');
try {
  const inputProps = {music: false, voice: false};
  const composition = await selectComposition({serveUrl, id: 'Showcase', inputProps, puppeteerInstance: browser});
  for (let i = 0; i < frames.length; i += 4) {
    await Promise.all(frames.slice(i, i + 4).map(async ([name, frame]) => {
      await renderStill({serveUrl, composition, inputProps, frame, puppeteerInstance: browser, output: path.join(output, `${name}.png`), scale: 0.5, logLevel: 'error'});
      console.log(`${name}: frame ${frame}`);
    }));
  }
  await writeFile(path.join(output, 'index.html'), `<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Price Verifier — Design preview</title>
<style>body{margin:0;padding:40px;background:#edf1f6;color:#142741;font:16px system-ui}h1{font-size:28px;margin:0 0 8px}p{color:#627086}main{display:grid;grid-template-columns:repeat(auto-fit,minmax(440px,1fr));gap:28px}figure{margin:0}img{display:block;width:100%;border-radius:10px}figcaption{margin:10px 0;font-size:14px}</style>
<h1>Price Verifier</h1><p>Showcase design review · 1920 × 1080 · 30 fps · 46 seconds</p>
<main>${frames.map(([name, frame]) => `<figure><img src="${name}.png" alt="${name.slice(3).replaceAll('-', ' ')}"><figcaption>${name.replaceAll('-', ' ')} · ${(frame / composition.fps).toFixed(1)}s</figcaption></figure>`).join('')}</main></html>`);
  console.log(`Preview saved to ${output}`);
} finally {
  await browser.close({silent: true});
}
