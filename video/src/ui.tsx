import React from 'react';
import {AbsoluteFill, Easing, interpolate, spring, useCurrentFrame, useVideoConfig} from 'remotion';
import {color, font} from './theme';
import {SCENES, SceneId, XFADE} from './timing';

export const clamp = {extrapolateLeft: 'clamp', extrapolateRight: 'clamp'} as const;

export const Background: React.FC = () => {
  const frame = useCurrentFrame();
  return (
    <AbsoluteFill style={{backgroundColor: color.bg}}>
      <div style={{position: 'absolute', left: 1000, top: 125, width: 1000, height: 850, backgroundImage: 'radial-gradient(rgba(36,91,234,0.12) 1px, transparent 1px)', backgroundSize: '24px 24px', opacity: 0.65, transform: `translateY(${Math.sin(frame / 150) * 8}px)`}} />
      <div style={{position: 'absolute', left: 96, right: 96, top: 126, height: 1, background: color.panelBorder}} />
    </AbsoluteFill>
  );
};

// Small vertical motion keeps cuts calm while the individual elements settle.
// The outgoing scene stays mounted for the crossfade.
const SLIDE = 26;

export const Scene: React.FC<{
  duration: number;
  first?: boolean;
  last?: boolean;
  children: React.ReactNode;
}> = ({duration, first, last, children}) => {
  const frame = useCurrentFrame();
  const enter = first ? 1 : interpolate(frame, [0, XFADE], [0, 1], {...clamp, easing: Easing.out(Easing.cubic)});
  const exit = last
    ? 0
    : interpolate(frame, [duration, duration + XFADE], [0, 1], {...clamp, easing: Easing.in(Easing.cubic)});
  return (
    <AbsoluteFill
      style={{
        opacity: enter * (1 - exit),
        transform: `translateY(${(1 - enter) * SLIDE - exit * SLIDE}px)`,
        fontFamily: font.body,
        color: color.text,
      }}
    >
      {children}
    </AbsoluteFill>
  );
};

export const useRise = (delay = 0) => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  return spring({frame: frame - delay, fps, config: {damping: 200, mass: 0.45}});
};

export const Rise: React.FC<{
  delay?: number;
  y?: number;
  x?: number;
  style?: React.CSSProperties;
  children: React.ReactNode;
}> = ({delay = 0, y = 30, x = 0, style, children}) => {
  const p = useRise(delay);
  return (
    <div style={{opacity: p, transform: `translate(${(1 - p) * x}px, ${(1 - p) * y}px)`, ...style}}>
      {children}
    </div>
  );
};

export const Kicker: React.FC<{children: React.ReactNode; tone?: string}> = ({children, tone = color.blue}) => (
  <div
    style={{
      display: 'flex',
      alignItems: 'center',
      gap: 14,
      fontFamily: font.mono,
      fontWeight: 500,
      fontSize: 20,
      letterSpacing: 2.4,
      textTransform: 'uppercase',
      color: tone,
    }}
  >
    <span style={{width: 24, height: 3, background: tone, flexShrink: 0}} />
    {children}
  </div>
);

export const Chip: React.FC<{children: React.ReactNode; style?: React.CSSProperties}> = ({children, style}) => (
  <div
    style={{
      display: 'flex',
      alignItems: 'center',
      gap: 10,
      padding: '13px 18px',
      borderRadius: 8,
      background: 'rgba(255,255,255,0.7)',
      border: `1px solid ${color.panelBorder}`,
      fontSize: 23,
      fontWeight: 500,
      color: color.text,
      whiteSpace: 'nowrap',
      ...style,
    }}
  >
    <span style={{width: 6, height: 6, borderRadius: '50%', background: color.blue, flexShrink: 0}} />
    {children}
  </div>
);

export const gradientText = (from: string, to: string): React.CSSProperties => ({
  backgroundImage: `linear-gradient(100deg, ${from}, ${to})`,
  WebkitBackgroundClip: 'text',
  backgroundClip: 'text',
  color: 'transparent',
});

export const ProductStage: React.FC<{left: number; top: number; width: number; height: number}> = ({left, top, width, height}) => {
  const frame = useCurrentFrame();
  return (
    <div style={{position: 'absolute', left, top, width, height, borderRadius: 32, background: color.navy, overflow: 'hidden'}}>
      {[0, 1, 2].map((i) => (
        <div key={i} style={{position: 'absolute', width: 440 + i * 170, height: 440 + i * 170, left: width / 2 - 220 - i * 85, top: height / 2 - 220 - i * 85, border: '1px solid rgba(173,203,255,0.12)', borderRadius: '50%', transform: `translateY(${Math.sin(frame / 70) * 8}px)`}} />
      ))}
    </div>
  );
};

const CHAPTERS: {id: SceneId; label: string}[] = [
  {id: 'intro', label: 'Meet Price Verifier'},
  {id: 'scan', label: 'The shopper experience'},
  {id: 'stats', label: 'Built for your store'},
  {id: 'portal', label: 'One place to manage it all'},
  {id: 'sync', label: 'Connected on your network'},
  {id: 'install', label: 'Ready to deploy'},
  {id: 'outro', label: 'The right price. Every scan.'},
];

export const FilmChrome: React.FC = () => {
  const frame = useCurrentFrame();
  const active = CHAPTERS.reduce((current, {id}, i) => frame >= SCENES[id].from ? i : current, 0);
  const fade = interpolate(frame, [0, 18], [0, 1], clamp) * interpolate(frame, [SCENES.end.from - 18, SCENES.end.from - 2], [1, 0], clamp);
  return (
    <AbsoluteFill style={{fontFamily: font.mono, color: color.muted, opacity: fade, pointerEvents: 'none'}}>
      <div style={{position: 'absolute', left: 96, top: 53, display: 'flex', alignItems: 'center', gap: 20}}>
        <svg width={36} height={28} viewBox="0 0 36 28" fill={color.blue}>
          {[0, 5, 9, 16, 20, 27, 32].map((x, i) => <rect key={x} x={x} y={0} width={i % 3 === 0 ? 4 : 2} height={28} />)}
        </svg>
        <span style={{fontSize: 18, letterSpacing: 2.2, color: color.text}}>PRICE VERIFIER</span>
        <span style={{width: 1, height: 22, background: color.panelBorder}} />
        <span style={{fontSize: 16, letterSpacing: 1.5}}>PRODUCT OVERVIEW</span>
      </div>
      <div style={{position: 'absolute', left: 96, right: 96, bottom: 36, display: 'flex', alignItems: 'center', gap: 24}}>
        <span style={{fontSize: 17, color: color.blue}}>{String(active + 1).padStart(2, '0')}</span>
        <span style={{fontFamily: font.body, fontSize: 19, width: 360}}>{CHAPTERS[active].label}</span>
        <div style={{display: 'flex', gap: 8, flex: 1}}>
          {CHAPTERS.map(({id}, i) => {
            const fill = interpolate(frame, [SCENES[id].from, SCENES[id].from + SCENES[id].duration], [0, 100], clamp);
            return <div key={id} style={{flex: 1, height: 3, background: color.panelBorder}}><div style={{width: `${fill}%`, height: '100%', background: i === active ? color.blue : '#8fa2c0'}} /></div>;
          })}
        </div>
        <span style={{fontSize: 16, letterSpacing: 1}}>NEWTON SCANNING SYSTEMS</span>
      </div>
    </AbsoluteFill>
  );
};
