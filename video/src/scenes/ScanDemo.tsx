import React from 'react';
import {Easing, interpolate, spring, useCurrentFrame, useVideoConfig} from 'remotion';
import {Device, PopShot, Shot, deviceAnchors} from '../Device';
import {color, font} from '../theme';
import {SCAN_HIT, SCAN_IDLE, SCAN_STEP} from '../timing';
import {PRODUCT_W, Product, ProductKind, barcodeLine} from '../Products';
import {Kicker, Rise, clamp} from '../ui';

const SCANS: {kind: ProductKind; code: string; shot: string}[] = [
  {kind: 'box', code: '480653306059', shot: 'app-price.png'},
  {kind: 'box', code: '480653306059', shot: 'app-promo.png'},
  {kind: 'mug', code: '0000000069083', shot: 'app-b1t1.png'},
  {kind: 'pouch', code: '0000049680218', shot: 'app-special.png'},
];

const STEPS = [
  {pill: 'Idle media', title: 'More than a price screen.', body: 'Your banners, videos and messages. Between every scan.'},
  {pill: 'Price', title: 'One scan. A clear answer.', body: 'Instant price lookups, right on the device. Even offline.'},
  {pill: 'Promos', title: 'Every offer. Right on screen.', body: 'Percent off, amount off or a fixed price. Applied automatically.'},
  {pill: 'Buy 1 Take 1', title: 'A great deal. Easy to see.', body: 'Buy 1 Take 1 offers, displayed with the price.'},
  {pill: 'Special price', title: 'Was. Now. You save.', body: 'Special prices with the savings clearly spelled out.'},
];

export const scanStart = (k: number) => SCAN_IDLE + k * SCAN_STEP;
export const scanHit = (k: number) => scanStart(k) + SCAN_HIT;
export const SCAN_COUNT = SCANS.length;

const stepStart = (i: number) => (i === 0 ? 0 : scanHit(i - 1));

const DEVICE = {size: 900, left: -35, top: 55};
// Resting top edge of the item held under the scanner.
const ITEM_TOP = 728;
const ITEM_SCALE = 0.72;
const TILT = -3;
// Frames into a scan step at which the laser switches on and the card leaves.
const LASER_ON = 8;
const CARD_EXIT = SCAN_STEP - 16;
const CARD_GONE = SCAN_STEP - 2;

const ProductCard: React.FC<{k: number; ledX: number; ledY: number}> = ({k, ledX, ledY}) => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const local = frame - scanStart(k);
  if (local < 0 || local > CARD_GONE) return null;

  const {kind, code} = SCANS[k];
  const enter = spring({frame: local, fps, config: {damping: 17, mass: 0.5}});
  const exit = interpolate(local, [CARD_EXIT, CARD_GONE], [0, 1], {...clamp, easing: Easing.in(Easing.cubic)});
  const top = ITEM_TOP + (1 - enter) * 340 + exit * 340;
  const left = ledX - PRODUCT_W / 2;
  const read = local >= SCAN_HIT;
  const laser = local >= LASER_ON && local < SCAN_HIT + 2;
  const flicker = 0.75 + 0.25 * Math.sin(local * 2.3);
  const okPulse = interpolate(local, [SCAN_HIT, SCAN_HIT + 5, SCAN_HIT + 24], [0, 1, 0], clamp);
  const line = barcodeLine(kind);

  return (
    <>
      {laser ? (
        <svg width={1920} height={1080} style={{position: 'absolute', left: 0, top: 0}}>
          <defs>
            <linearGradient id={`beam-${k}`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stopColor={color.red} stopOpacity={0.5 * flicker} />
              <stop offset="1" stopColor={color.red} stopOpacity={0.1} />
            </linearGradient>
          </defs>
          <polygon
            points={`${ledX - 26},${ledY + 14} ${ledX + 26},${ledY + 14} ${ledX + (line.x2 - PRODUCT_W / 2) * ITEM_SCALE},${top + line.y * ITEM_SCALE} ${ledX + (line.x1 - PRODUCT_W / 2) * ITEM_SCALE},${top + line.y * ITEM_SCALE}`}
            fill={`url(#beam-${k})`}
          />
        </svg>
      ) : null}
      <div
        style={{
          position: 'absolute',
          left,
          top,
          transform: `rotate(${TILT + (1 - enter) * -6}deg) scale(${ITEM_SCALE})`,
          transformOrigin: '50% 0',
          filter: `drop-shadow(0 30px 36px rgba(28,45,100,0.28)) drop-shadow(0 0 ${2 + 26 * okPulse}px rgba(0,230,118,${okPulse}))`,
        }}
      >
        <Product kind={kind} code={code} id={`item-${k}`} laser={laser ? flicker : null} />
        {read ? (
          <div
            style={{
              position: 'absolute',
              right: -8,
              top: -8,
              width: 48,
              height: 48,
              borderRadius: 24,
              background: color.led,
              transform: `scale(${spring({frame: local - SCAN_HIT, fps, config: {damping: 12, mass: 0.4}})})`,
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <svg width={26} height={26} viewBox="0 0 24 24" fill="none" stroke="#052e16" strokeWidth={3.5} strokeLinecap="round" strokeLinejoin="round">
              <path d="M5 12.5l4.5 4.5L19 7.5" />
            </svg>
          </div>
        ) : null}
      </div>
    </>
  );
};

export const ScanDemo: React.FC = () => {
  const frame = useCurrentFrame();
  const float = Math.sin(frame / 34) * 5;
  const scanner = deviceAnchors(DEVICE.size).scanner;
  const ledX = DEVICE.left + scanner.x;
  const ledY = DEVICE.top + float + scanner.y;

  let step = 0;
  for (let i = 1; i < STEPS.length; i++) {
    if (frame >= stepStart(i)) step = i;
  }

  const flash = SCANS.reduce(
    (max, _, k) => Math.max(max, interpolate(frame - scanHit(k), [0, 2, 16], [0, 1, 0], clamp)),
    0,
  );

  return (
    <>
      <div style={{position: 'absolute', left: 96, top: 168, width: 660, height: 796, borderRadius: 32, background: color.ice, overflow: 'hidden'}}>
        <div style={{position: 'absolute', width: 590, height: 590, left: 35, top: 85, border: '1px solid rgba(36,91,234,0.15)', borderRadius: '50%'}} />
        <div style={{position: 'absolute', right: 26, bottom: 28, fontFamily: font.mono, fontSize: 15, color: color.blue, letterSpacing: 2}}>SCAN &amp; CHECK</div>
      </div>
      <Device size={DEVICE.size} flash={flash} style={{left: DEVICE.left, top: DEVICE.top + float}}>
        <Shot name="app-idle.png" />
        {SCANS.map((s, k) => (
          <PopShot key={k} name={s.shot} from={scanHit(k)} />
        ))}
      </Device>

      <div style={{position: 'absolute', inset: 0, clipPath: 'inset(168px 1164px 116px 96px round 32px)'}}>
        {SCANS.map((_, k) => (
          <ProductCard key={k} k={k} ledX={ledX} ledY={ledY} />
        ))}
      </div>

      <div style={{position: 'absolute', left: 846, top: 254, width: 924}}>
        <Rise delay={4} x={40} y={0}>
          <Kicker>Made for the sales floor</Kicker>
        </Rise>

        <div style={{position: 'relative', height: 364, marginTop: 38}}>
          {STEPS.map((s, i) => {
            const start = stepStart(i);
            const end = i + 1 < STEPS.length ? stepStart(i + 1) : Infinity;
            if (frame < start - 1 || frame > end) return null;
            const fadeIn = interpolate(frame, [start + (i === 0 ? 6 : 1), start + (i === 0 ? 16 : 9)], [0, 1], {
              ...clamp,
              easing: Easing.out(Easing.cubic),
            });
            const fadeOut = Number.isFinite(end) ? interpolate(frame, [end - 6, end - 1], [1, 0], clamp) : 1;
            return (
              <div
                key={i}
                style={{
                  position: 'absolute',
                  inset: 0,
                  opacity: fadeIn * fadeOut,
                  transform: `translateX(${(1 - fadeIn) * 50}px)`,
                }}
              >
                <div style={{fontFamily: font.display, fontWeight: 600, fontSize: 86, maxWidth: 850, lineHeight: 1.12, letterSpacing: -3.8}}>
                  {s.title}
                </div>
                <div style={{marginTop: 28, fontSize: 33, maxWidth: 800, lineHeight: 1.5, color: color.muted}}>{s.body}</div>
              </div>
            );
          })}
        </div>

        <Rise delay={12} style={{display: 'flex', gap: 16, marginTop: 38, width: 900}}>
          {STEPS.map((s, i) => {
            const active = i === step;
            const done = i < step;
            return (
              <div
                key={i}
                style={{
                  flex: 1,
                  padding: '20px 0 0',
                  fontSize: 21,
                  fontWeight: active ? 700 : 500,
                  whiteSpace: 'nowrap',
                  color: active ? color.blue : done ? color.text : color.faint,
                  borderTop: `3px solid ${active ? color.blue : done ? '#9cb0cf' : color.panelBorder}`,
                }}
              >
                <div style={{fontFamily: font.mono, fontSize: 16, marginBottom: 12}}>{String(i + 1).padStart(2, '0')}</div>
                {s.pill}
              </div>
            );
          })}
        </Rise>
      </div>
    </>
  );
};
