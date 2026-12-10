import React from 'react';
import {Easing, interpolate, useCurrentFrame} from 'remotion';
import {color, font} from '../theme';
import {Kicker, Rise, clamp} from '../ui';

// The counter runs up to this, then "K+" makes it read as 100K+.
const COUNT_TO = 100;

const Tile: React.FC<{delay: number; index: string; value: React.ReactNode; label: string; detail: string}> = ({
  delay,
  index,
  value,
  label,
  detail,
}) => (
  <Rise
    delay={delay}
    y={26}
    style={{
      flex: 1,
      borderLeft: '1px solid rgba(255,255,255,0.18)',
      paddingLeft: 30,
    }}
  >
    <div style={{fontFamily: font.mono, fontSize: 18, color: '#90aacb', marginBottom: 44}}>{index}</div>
    <div style={{fontFamily: font.display, fontWeight: 600, fontSize: 70, letterSpacing: -3, lineHeight: 1.1, whiteSpace: 'nowrap', color: color.lime}}>
      {value}
    </div>
    <div style={{marginTop: 24, fontSize: 29, fontWeight: 600, color: '#fff'}}>{label}</div>
    <div style={{marginTop: 12, fontSize: 24, lineHeight: 1.5, color: '#a5b8d0', maxWidth: 295}}>{detail}</div>
  </Rise>
);

export const Stats: React.FC = () => {
  const frame = useCurrentFrame();
  const count = Math.round(interpolate(frame, [10, 40], [0, COUNT_TO], {...clamp, easing: Easing.out(Easing.cubic)}));

  return (
    <div style={{position: 'absolute', left: 96, right: 96, top: 168, bottom: 132, borderRadius: 32, background: color.navy, padding: '62px 60px', boxSizing: 'border-box', overflow: 'hidden'}}>
      <div style={{position: 'absolute', width: 780, height: 780, right: -370, top: -490, border: '1px solid rgba(255,255,255,0.12)', borderRadius: '50%'}} />
      <Rise delay={3} y={12}>
        <Kicker tone={color.lime}>Built for your store</Kicker>
      </Rise>
      <Rise delay={6} y={24} style={{fontFamily: font.display, fontWeight: 600, fontSize: 80, letterSpacing: -3, marginTop: 26, color: '#fff'}}>
        Big catalogs. Fast answers.
      </Rise>

      <div style={{display: 'flex', gap: 30, marginTop: 68}}>
        <Tile delay={10} index="01 / CAPACITY" value={<>{count}<span style={{fontSize: 48}}>K+</span></>} label="Products supported" detail="Room for your growing catalog." />
        <Tile delay={14} index="02 / SPEED" value="Offline" label="Instant price lookups" detail="Stored right on the terminal." />
        <Tile delay={18} index="03 / SCANNING" value={<span style={{fontSize: 52}}>EAN + UPC</span>} label="Familiar barcodes" detail="Formats matched automatically." />
        <Tile delay={22} index="04 / CONTROL" value="PIN" label="Protected admin access" detail="Keep store settings in your hands." />
      </div>
    </div>
  );
};
