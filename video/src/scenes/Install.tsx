import React from 'react';
import {interpolate, useCurrentFrame} from 'remotion';
import {color, font, shadow} from '../theme';
import {Chip, Kicker, Rise, clamp} from '../ui';

// A stylised installer run. The steps mirror server-installer/README-install.txt.
const LINES: {at: number; text: string; tone?: string; ok?: boolean; typed?: boolean}[] = [
  {at: 10, text: 'install.cmd', typed: true},
  {at: 26, text: 'Port [8000]:', tone: '#94aac6'},
  {at: 33, text: 'Installing to C:\\PriceVerifier', tone: '#94aac6'},
  {at: 41, text: 'Starts automatically at boot', ok: true},
  {at: 48, text: 'Firewall: local network only', ok: true},
  {at: 55, text: 'Existing data kept on upgrade', ok: true},
  {at: 64, text: 'Enter this address on the scanners:', tone: '#94aac6'},
  {at: 69, text: 'http://192.168.0.130:8000', tone: '#89b6ff'},
];
const TYPE_FRAMES = 12;

const TARGETS = [
  {name: 'Windows 10 / 11 / Server', body: 'Double-click install.cmd.'},
  {name: 'Linux', body: 'One install.sh, runs as a service.'},
  {name: 'cPanel / Apache hosting', body: 'Or upload the portal folder.'},
];

export const Install: React.FC = () => {
  const frame = useCurrentFrame();

  return (
    <>
      <div style={{position: 'absolute', left: 96, top: 194, width: 950}}>
        <Rise delay={3} x={-40} y={0}>
          <Kicker>Simple to deploy</Kicker>
        </Rise>
        <Rise delay={6} y={24} style={{fontFamily: font.display, fontWeight: 600, fontSize: 84, letterSpacing: -3.5, marginTop: 26, whiteSpace: 'nowrap'}}>
          Up in minutes.
        </Rise>
        <Rise delay={10} y={20} style={{fontSize: 32, color: color.muted, marginTop: 16}}>
          Offline installer. Nothing else to download.
        </Rise>
      </div>

      <Rise
        delay={8}
        y={50}
        style={{
          position: 'absolute',
          left: 96,
          top: 448,
          width: 880,
          height: 490,
          borderRadius: 16,
          overflow: 'hidden',
          background: color.navy,
          border: `1.5px solid ${color.panelBorder}`,
          boxShadow: shadow.lifted,
        }}
      >
        <div style={{height: 56, borderBottom: '1px solid rgba(255,255,255,0.13)', display: 'flex', alignItems: 'center', gap: 20, padding: '0 24px', fontSize: 18, fontWeight: 500, color: '#a8bed8'}}>
          <span style={{display: 'flex', gap: 7}}>{[0, 1, 2].map((i) => <span key={i} style={{width: 8, height: 8, background: '#607995', borderRadius: '50%'}} />)}</span>
          Price Verifier Server installer
        </div>
        <div style={{padding: '26px 32px', fontFamily: font.mono, fontWeight: 500, fontSize: 24, lineHeight: 1.85}}>
          {LINES.map((line, i) => {
            if (frame < line.at) return null;
            const chars = line.typed ? Math.floor(interpolate(frame, [line.at, line.at + TYPE_FRAMES], [0, line.text.length], clamp)) : line.text.length;
            const caret = line.typed && frame < line.at + TYPE_FRAMES + 4;
            return (
              <div key={i} style={{display: 'flex', alignItems: 'center', gap: 16, color: line.tone ?? '#f0f5fc', opacity: interpolate(frame, [line.at, line.at + 4], [0, 1], clamp)}}>
                {line.typed ? <span style={{color: color.lime, fontWeight: 700}}>&gt;</span> : null}
                {line.ok ? <span style={{color: color.lime, fontWeight: 700}}>OK</span> : null}
                <span style={{fontWeight: line.tone === color.blue ? 700 : 500}}>
                  {line.text.slice(0, chars)}
                  {caret ? <span style={{background: color.lime, marginLeft: 2}}>&nbsp;</span> : null}
                </span>
              </div>
            );
          })}
        </div>
      </Rise>

      <div style={{position: 'absolute', left: 1070, top: 352, width: 754, display: 'flex', flexDirection: 'column', gap: 20}}>
        {TARGETS.map((target, i) => (
          <Rise
            key={i}
            delay={12 + i * 6}
            x={70}
            y={0}
            style={{
              padding: '28px 0',
              display: 'flex',
              gap: 28,
              borderBottom: `1px solid ${color.panelBorder}`,
            }}
          >
            <div style={{fontFamily: font.mono, color: color.blue, fontSize: 20, paddingTop: 8}}>0{i + 1}</div>
            <div>
              <div style={{fontFamily: font.display, fontWeight: 600, fontSize: 35, letterSpacing: -1}}>{target.name}</div>
              <div style={{marginTop: 12, fontSize: 27, lineHeight: 1.4, color: color.muted}}>{target.body}</div>
            </div>
          </Rise>
        ))}
        <div style={{display: 'flex', flexWrap: 'wrap', gap: 14, marginTop: 12}}>
          <Rise delay={36}>
            <Chip>No internet needed</Chip>
          </Rise>
          <Rise delay={40}>
            <Chip>LAN-only by default</Chip>
          </Rise>
        </div>
      </div>
    </>
  );
};
