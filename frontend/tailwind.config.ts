import type { Config } from 'tailwindcss'

const config: Config = {
  content: [
    './src/pages/**/*.{js,ts,jsx,tsx,mdx}',
    './src/components/**/*.{js,ts,jsx,tsx,mdx}',
    './src/app/**/*.{js,ts,jsx,tsx,mdx}',
  ],
  theme: {
    extend: {
      colors: {
        dgtt: {
          50:  '#e8f5ee',
          100: '#c5e4d2',
          200: '#9dd0b2',
          300: '#6fb98e',
          400: '#4aa872',
          500: '#055f2d',
          600: '#044a23',
          700: '#03381a',
          800: '#022712',
          900: '#01160a',
        },
      },
    },
  },
  plugins: [],
}

export default config
