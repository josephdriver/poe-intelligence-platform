import {defineConfig} from '@playwright/test';
export default defineConfig({testDir:'tests/browser',use:{baseURL:process.env.TEST_URL??'http://127.0.0.1:8781',launchOptions:{executablePath:process.env.CHROMIUM_PATH}}});
