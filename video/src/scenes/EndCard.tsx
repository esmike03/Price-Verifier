import React from 'react';
import {AbsoluteFill, Easing, Img, interpolate, staticFile, useCurrentFrame} from 'remotion';
import {clamp} from '../ui';
import {color, font} from '../theme';

// The outro fades to white, so this card starts on white and brings the
// company logo up in the centre.
export const EndCard: React.FC = () => {
  const frame = useCurrentFrame();
  const appear = interpolate(frame, [4, 34], [0, 1], {...clamp, easing: Easing.out(Easing.cubic)});

  return (
    <AbsoluteFill style={{background: '#fff', alignItems: 'center', justifyContent: 'center'}}>
      <div style={{position: 'absolute', top: 280, fontFamily: font.mono, fontSize: 18, letterSpacing: 4, color: color.muted, opacity: appear}}>A SOLUTION BY</div>
      <Img
        src={staticFile('brand/newton-logo.png')}
        style={{
          width: 860,
          opacity: appear,
          transform: `translateY(${(1 - appear) * 24}px) scale(${0.94 + appear * 0.06})`,
        }}
      />
      <div style={{position: 'absolute', top: 756, display: 'flex', alignItems: 'center', gap: 28, opacity: interpolate(frame, [22, 48], [0, 1], clamp)}}>
        <span style={{width: 64, height: 1, background: color.panelBorder}} />
        <span style={{fontFamily: font.body, fontSize: 25, color: color.muted}}>The right price, on every scan.</span>
        <span style={{width: 64, height: 1, background: color.panelBorder}} />
      </div>
    </AbsoluteFill>
  );
};

// Small logo pinned to the top-right corner for the rest of the video.
export const CornerLogo: React.FC<{fadeOutAt: number}> = ({fadeOutAt}) => {
  const frame = useCurrentFrame();
  const opacity =
    interpolate(frame, [6, 24], [0, 1], clamp) * interpolate(frame, [fadeOutAt - 16, fadeOutAt - 2], [1, 0], clamp);
  return (
    <Img
      src={staticFile('brand/newton-logo.png')}
      style={{position: 'absolute', top: 40, right: 96, width: 190, opacity}}
    />
  );
};
