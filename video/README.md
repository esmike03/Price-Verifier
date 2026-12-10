# Price Verifier showcase

A 46-second, 1920 × 1080 product film built in Remotion at 30 fps.

Run these commands from the `video` folder:

```powershell
npm run studio   # Scrub the timeline and preview with audio
npm run check    # Check TypeScript
npm run preview  # Render a visual review of all scenes
npm run render   # Export the full MP4 with narration and music
```

The review gallery is written to `out/design-preview/index.html`. The video is
written to `out/price-verifier-showcase.mp4`.

Scene layouts live in `src/scenes`. Shared colors, fonts, motion and chapter
navigation live in `src/theme.ts` and `src/ui.tsx`. Scene timing lives in
`src/timing.ts`; it stays aligned to the existing music and narration.

Fonts, product screenshots, terminal artwork, Newton branding and audio are
bundled locally in `public`, so the video has no network dependencies at render
time.
