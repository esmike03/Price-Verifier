import React from 'react';
import {Easing, interpolate, useCurrentFrame} from 'remotion';
import {Device, Shot} from '../Device';
import {color, font, shadow} from '../theme';
import {Chip, Kicker, ProductStage, Rise, clamp} from '../ui';

export const Intro: React.FC = () => {
  const frame = useCurrentFrame();
  const slide = interpolate(frame, [0, 40], [1, 0], {...clamp, easing: Easing.out(Easing.cubic)});

  return (
    <>
      <Rise delay={5} y={24} style={{position: 'absolute', left: 990, top: 168}}>
        <ProductStage left={0} top={0} width={834} height={780} />
      </Rise>
      <div style={{position: 'absolute', left: 96, top: 232, width: 860}}>
        <Rise delay={4} y={16}>
          <Kicker>A smarter in-store experience</Kicker>
        </Rise>
        <div style={{fontFamily: font.display, fontWeight: 700, fontSize: 142, lineHeight: 1.04, letterSpacing: -7, marginTop: 34}}>
          <Rise delay={8} y={36}>
            Price
          </Rise>
          <Rise delay={12} y={36} style={{color: color.blue}}>
            Verifier<span style={{color: color.text}}>.</span>
          </Rise>
        </div>
        <Rise delay={20} y={24} style={{marginTop: 34, fontSize: 40, fontWeight: 400, color: color.muted, lineHeight: 1.4}}>
          Scan it. See the price.<br />Keep shopping.
        </Rise>
        <Rise delay={28} style={{display: 'flex', gap: 12, marginTop: 40}}>
          <Chip>Android terminal</Chip>
          <Chip>Web portal &amp; server</Chip>
        </Rise>
      </div>

      <Device
        size={1090}
        style={{
          left: 833 + slide * 250,
          top: 8 + Math.sin(frame / 45) * 5,
          opacity: interpolate(frame, [0, 14], [0, 1], clamp),
        }}
      >
        <Shot name="app-idle.png" />
      </Device>
      <Rise delay={38} x={-20} y={0} style={{position: 'absolute', left: 960, top: 826, padding: '19px 25px', borderRadius: 12, background: '#fff', boxShadow: shadow.lifted, display: 'flex', alignItems: 'center', gap: 16}}>
        <div style={{width: 38, height: 38, borderRadius: '50%', background: '#e5f5ed', display: 'flex', alignItems: 'center', justifyContent: 'center'}}>
          <span style={{width: 10, height: 10, borderRadius: '50%', background: color.green}} />
        </div>
        <div>
          <div style={{fontSize: 24, fontWeight: 600}}>Ready for the next scan</div>
          <div style={{fontSize: 18, color: color.muted, marginTop: 4}}>Fast answers. Even offline.</div>
        </div>
      </Rise>
    </>
  );
};
