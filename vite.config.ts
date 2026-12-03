/// <reference types="vitest/config" />
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  build: {
    // Phones as old as iOS 15 (iPhone 6s and 7). The default target starts at iOS 16.4 and writes screen-size
    // rules in a syntax older phones ignore, so they got the desktop layout.
    target: ['chrome87', 'edge88', 'firefox78', 'safari15', 'ios15'],
  },
  test: {
    environment: 'jsdom',
    include: ['src/**/*.test.{ts,tsx,js}'],
    setupFiles: ['./src/test/setup.ts'],
    // Customers are in the Philippines: time tests run in Manila time on every machine, CI included.
    env: { TZ: 'Asia/Manila' },
    restoreMocks: true,
    // A busy computer runs these tests slowly. Give up only when something is really stuck, not just slow.
    testTimeout: 30_000,
  },
})
