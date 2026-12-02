# Tailwind build

`public/assets/tailwind.css` is a compiled, minified stylesheet — not the
Tailwind "Play CDN" `<script>` tag. Tailwind's own docs say the CDN build
isn't meant for production (no purging, a runtime compiler shipped to every
visitor, no caching), so this project builds a small static CSS file
instead, the same way a real Tailwind project does.

It's already built and committed in `public/assets/tailwind.css`, so you
don't need Node.js just to run the app. You only need this if you change
`public/index.html` or `public/assets/app.js` in a way that uses new
Tailwind classes, and want the stylesheet to include them.

```bash
cd build
npm install
npm run build     # one-off build
npm run watch      # rebuilds automatically while you edit the frontend
```

`tailwind.config.js`'s `content` setting scans `public/**/*.{html,js}` for
class names; `safelist` lists a handful of classes that `app.js` assembles
dynamically (via template-string concatenation) rather than writing out in
full, which Tailwind's scanner can't see on its own.
