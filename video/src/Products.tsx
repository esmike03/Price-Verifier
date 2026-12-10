import React from 'react';
import {random} from 'remotion';
import {font} from './theme';

// Drawn store items for the scan scene. Each one carries a barcode sticker;
// `label` is where that sticker sits inside the item's box, so the scanner
// beam can aim at it.

export type ProductKind = 'box' | 'mug' | 'pouch';

type Rect = {x: number; y: number; w: number; h: number};

export const PRODUCT_W = 300;
export const PRODUCT_H = 310;

// Decorative bars seeded from the barcode digits (not a scannable symbol).
const Barcode: React.FC<{code: string; width: number; height: number}> = ({code, width, height}) => {
  const bars: {x: number; w: number}[] = [];
  let x = 0;
  for (let i = 0; ; i++) {
    const w = 2 + Math.floor(random(`${code}-w-${i}`) * 3) * 2;
    const gap = 2 + Math.floor(random(`${code}-g-${i}`) * 3) * 2;
    if (x + w > width) break;
    bars.push({x, w});
    x += w + gap;
  }
  return (
    <svg width={width} height={height} style={{display: 'block'}}>
      {bars.map((b) => (
        <rect key={b.x} x={b.x} y={0} width={b.w} height={height} fill="#0f172a" />
      ))}
    </svg>
  );
};

const BAR_PAD = 12;
const DIGITS_H = 22;

// Where the scan line crosses the sticker, inside the item's box.
export const barcodeLine = (kind: ProductKind) => {
  const {label, title} = PRODUCTS[kind];
  const top = label.y + BAR_PAD + (title ? 18 : 0);
  const barH = label.h - BAR_PAD * 2 - DIGITS_H - (title ? 18 : 0);
  return {x1: label.x + BAR_PAD, x2: label.x + label.w - BAR_PAD, y: top + barH / 2};
};

const Sticker: React.FC<{kind: ProductKind; code: string; laser: number | null}> = ({kind, code, laser}) => {
  const {label, title, round} = PRODUCTS[kind];
  const barH = label.h - BAR_PAD * 2 - DIGITS_H - (title ? 18 : 0);
  return (
    <div
      style={{
        position: 'absolute',
        left: label.x,
        top: label.y,
        width: label.w,
        height: label.h,
        padding: BAR_PAD,
        boxSizing: 'border-box',
        borderRadius: round ?? 6,
        background: '#fff',
        boxShadow: '0 1px 3px rgba(15,23,42,0.25)',
        display: 'flex',
        flexDirection: 'column',
        alignItems: 'center',
      }}
    >
      {title ? <div style={{height: 18, fontSize: 13, fontWeight: 700, color: '#0f172a', lineHeight: '14px'}}>{title}</div> : null}
      <div style={{position: 'relative'}}>
        <Barcode code={code} width={label.w - BAR_PAD * 2} height={barH} />
        {laser === null ? null : (
          <div
            style={{
              position: 'absolute',
              left: -16,
              right: -16,
              top: barH / 2 - 2,
              height: 4,
              borderRadius: 2,
              background: '#ef4444',
              opacity: laser,
              boxShadow: '0 0 18px 4px #ef4444',
            }}
          />
        )}
      </div>
      <div style={{height: DIGITS_H, paddingTop: 4, fontFamily: font.mono, fontWeight: 500, fontSize: 13, letterSpacing: 1.5, color: '#334155'}}>
        {code}
      </div>
    </div>
  );
};

const Box: React.FC<{id: string}> = ({id}) => (
  <svg width={PRODUCT_W} height={PRODUCT_H} viewBox={`0 0 ${PRODUCT_W} ${PRODUCT_H}`}>
    <defs>
      <linearGradient id={`${id}-front`} x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stopColor="#fb923c" />
        <stop offset="1" stopColor="#ea580c" />
      </linearGradient>
    </defs>
    <polygon points="12,44 52,14 292,14 252,44" fill="#fdba74" />
    <polygon points="252,44 292,14 292,276 252,306" fill="#c2410c" />
    <rect x={12} y={44} width={240} height={262} fill={`url(#${id}-front)`} />
    <rect x={12} y={44} width={240} height={10} fill="#9a3412" opacity={0.35} />
    {/* Bubbles */}
    <circle cx={44} cy={78} r={9} fill="#fff" opacity={0.25} />
    <circle cx={226} cy={72} r={6} fill="#fff" opacity={0.25} />
    <circle cx={214} cy={124} r={4} fill="#fff" opacity={0.25} />
    <text x={132} y={92} textAnchor="middle" fontFamily={font.display} fontWeight={800} fontSize={34} fill="#fff" letterSpacing={1}>
      BAKING
    </text>
    <text x={132} y={126} textAnchor="middle" fontFamily={font.display} fontWeight={800} fontSize={34} fill="#fff" letterSpacing={1}>
      SODA
    </text>
    <text x={132} y={146} textAnchor="middle" fontFamily={font.body} fontWeight={600} fontSize={13} fill="#fff7ed">
      Pure sodium bicarbonate
    </text>
    <text x={132} y={292} textAnchor="middle" fontFamily={font.body} fontWeight={700} fontSize={13} fill="#fff7ed" letterSpacing={1}>
      NET WT 454 g
    </text>
    {/* Side panel lettering */}
    <text x={0} y={0} transform="translate(276,170) rotate(-90)" textAnchor="middle" fontFamily={font.display} fontWeight={800} fontSize={16} fill="#fed7aa" opacity={0.8}>
      BAKING SODA
    </text>
  </svg>
);

const Mug: React.FC<{id: string}> = ({id}) => (
  <svg width={PRODUCT_W} height={PRODUCT_H} viewBox={`0 0 ${PRODUCT_W} ${PRODUCT_H}`}>
    <defs>
      <linearGradient id={`${id}-glass`} x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" stopColor="#cbd5e1" stopOpacity={0.75} />
        <stop offset="0.35" stopColor="#f1f5f9" stopOpacity={0.45} />
        <stop offset="0.7" stopColor="#e2e8f0" stopOpacity={0.5} />
        <stop offset="1" stopColor="#94a3b8" stopOpacity={0.7} />
      </linearGradient>
    </defs>
    {/* Handle */}
    <path d="M 224 92 C 296 92, 300 222, 224 228" fill="none" stroke="#94a3b8" strokeOpacity={0.75} strokeWidth={24} strokeLinecap="round" />
    <path d="M 226 100 C 286 102, 288 214, 226 220" fill="none" stroke="#fff" strokeOpacity={0.7} strokeWidth={5} strokeLinecap="round" />
    {/* Body */}
    <rect x={38} y={40} width={190} height={258} rx={28} fill={`url(#${id}-glass)`} stroke="#64748b" strokeOpacity={0.6} strokeWidth={3} />
    {/* Thick glass base */}
    <rect x={44} y={258} width={178} height={36} rx={20} fill="#cbd5e1" fillOpacity={0.7} />
    {/* Rim */}
    <ellipse cx={133} cy={42} rx={95} ry={15} fill="#f8fafc" fillOpacity={0.85} stroke="#64748b" strokeOpacity={0.6} strokeWidth={3} />
    <ellipse cx={133} cy={44} rx={80} ry={9} fill="#cbd5e1" fillOpacity={0.6} />
    {/* Highlights */}
    <rect x={56} y={66} width={13} height={180} rx={6.5} fill="#fff" opacity={0.85} />
    <rect x={204} y={70} width={6} height={160} rx={3} fill="#fff" opacity={0.6} />
  </svg>
);

const Pouch: React.FC<{id: string}> = ({id}) => (
  <svg width={PRODUCT_W} height={PRODUCT_H} viewBox={`0 0 ${PRODUCT_W} ${PRODUCT_H}`}>
    <defs>
      <linearGradient id={`${id}-body`} x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" stopColor="#f5e6d3" />
        <stop offset="0.4" stopColor="#fffaf3" />
        <stop offset="1" stopColor="#e9d5bc" />
      </linearGradient>
    </defs>
    <path d="M 44 14 L 256 14 L 270 284 Q 150 312 30 284 Z" fill={`url(#${id}-body)`} />
    {/* Top seal with a zigzag edge */}
    <path d="M 44 14 L 256 14 L 257 40 L 43 40 Z" fill="#7c2d12" />
    <path
      d={`M 43 40 ${Array.from({length: 22}, (_, i) => `L ${43 + (i + 0.5) * 9.7} ${i % 2 ? 40 : 45}`).join(' ')} L 257 40 Z`}
      fill="#7c2d12"
    />
    <circle cx={62} cy={27} r={5} fill="#fffaf3" />
    {/* Brand band */}
    <path d="M 41 64 L 259 64 L 262 134 Q 150 150 38 134 Z" fill="#92400e" />
    <text x={150} y={102} textAnchor="middle" fontFamily={font.display} fontWeight={800} fontSize={32} fill="#fff" letterSpacing={1}>
      KREMATOP
    </text>
    <text x={150} y={124} textAnchor="middle" fontFamily={font.body} fontWeight={600} fontSize={14} fill="#fde68a">
      Coffee creamer
    </text>
    {/* Coffee swirl */}
    <path d="M 36 252 C 90 232, 140 270, 190 250 S 250 236, 266 246 L 269 284 Q 150 312 31 284 Z" fill="#b45309" opacity={0.9} />
    <text x={150} y={286} textAnchor="middle" fontFamily={font.body} fontWeight={700} fontSize={14} fill="#fff7ed" letterSpacing={1}>
      1 kg
    </text>
  </svg>
);

const PRODUCTS: Record<ProductKind, {art: React.FC<{id: string}>; label: Rect; title?: string; round?: number}> = {
  box: {art: Box, label: {x: 34, y: 158, w: 196, h: 104}},
  mug: {art: Mug, label: {x: 64, y: 112, w: 140, h: 112}, title: 'Clear Coffee Mug', round: 10},
  pouch: {art: Pouch, label: {x: 62, y: 152, w: 176, h: 92}},
};

// `laser` is the scan line's opacity, or null while the scanner is off.
export const Product: React.FC<{kind: ProductKind; code: string; id: string; laser: number | null}> = ({
  kind,
  code,
  id,
  laser,
}) => {
  const Art = PRODUCTS[kind].art;
  return (
    <div style={{position: 'relative', width: PRODUCT_W, height: PRODUCT_H}}>
      <Art id={id} />
      <Sticker kind={kind} code={code} laser={laser} />
    </div>
  );
};
