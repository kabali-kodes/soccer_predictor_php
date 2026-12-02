/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "../index.php",
    "../public/**/*.{html,js,php}",
  ],
  safelist: [
    'bg-pitch', 'bg-pitch-dark', 'text-white', 'text-slate-600', 'hover:bg-slate-100',
    'bg-amber-400', 'bg-sky-500', 'bg-red-400',
  ],
  theme: {
    extend: {
      colors: {
        pitch: { DEFAULT: '#0f7a3d', dark: '#0a5c2c' },
        ink: '#0f172a',
      },
    },
  },
  plugins: [],
};

