import React from 'react';
import {AbsoluteFill, Easing, interpolate, useCurrentFrame} from 'remotion';
import {Device, Shot} from '../Device';
import {color, font} from '../theme';
import {Chip, Kicker, ProductStage, Rise, clamp} from '../ui';

const SHOTS = ['app-price.png', 'app-promo.png', 'app-special.png'];
const HOLD = 34;
// Slightly tighter than the default chip so all three fit on one row.
const CHIP = {fontSize: 21, padding: '13px 16px'};

export const Outro: React.FC<{duration: number}> = ({duration}) => {
  const frame = useCurrentFrame();
  const slide = interpolate(frame, [0, 34], [1, 0], {...clamp, easing: Easing.out(Easing.cubic)});
  const float = Math.sin(frame / 30) * 6;

  return (
    <>
      <Rise delay={4} y={24} style={{position: 'absolute', left: 96, top: 168}}>
        <ProductStage left={0} top={0} width={770} height={780} />
      </Rise>
      <Device
        size={1020}
        style={{left: -58 - slide * 200, top: 38 + float, opacity: interpolate(frame, [0, 14], [0, 1], clamp)}}
      >
        {SHOTS.map((name, i) => (
          <Shot key={name} name={name} style={{opacity: i === 0 ? 1 : interpolate(frame, [i * HOLD + 10, i * HOLD + 18], [0, 1], clamp)}} />
        ))}
      </Device>

      <div style={{position: 'absolute', left: 976, top: 260, width: 848}}>
        <Rise delay={4} y={16}><Kicker>Confidence at every aisle</Kicker></Rise>
        <div style={{fontFamily: font.display, fontWeight: 700, fontSize: 132, lineHeight: 1.06, letterSpacing: -6, marginTop: 32}}>
          <Rise delay={6} y={30}>
            Price
          </Rise>
          <Rise delay={10} y={30} style={{color: color.blue}}>
            Verifier<span style={{color: color.text}}>.</span>
          </Rise>
        </div>
        <Rise delay={18} y={24} style={{marginTop: 32, fontSize: 38, fontWeight: 400, color: color.muted}}>
          The right price, on every scan.
        </Rise>
        <div style={{display: 'flex', gap: 10, marginTop: 42}}>
          <Rise delay={26}>
            <Chip style={CHIP}>Android app</Chip>
          </Rise>
          <Rise delay={30}>
            <Chip style={CHIP}>Web portal</Chip>
          </Rise>
          <Rise delay={34}>
            <Chip style={CHIP}>Windows &amp; Linux</Chip>
          </Rise>
        </div>
      </div>

      <AbsoluteFill style={{background: '#fff', opacity: interpolate(frame, [duration - 16, duration - 2], [0, 1], clamp)}} />
    </>
  );
};
