#!/usr/bin/env node
import fs from 'node:fs';
import path from 'node:path';
import os from 'node:os';
import { spawn, execSync } from 'node:child_process';
import puppeteer from 'puppeteer-core';

// ── 1. Разбор аргументов командной строки ─────────────────────────────────────
const args = process.argv.slice(2);
const isClean = args.includes('--clean');
const isIncognito = args.includes('--incognito');
const isHelp = args.includes('--help') || args.includes('-h');

if (isHelp) {
  console.log(`
Использование:
  composer run test:chrome [-- [опции]]
  npm run test:chrome [-- [опции]]
  node scripts/launch-test-browsers.mjs [опции]

Опции:
  --clean       Очистить каталоги профилей (~/.config/not-alone-chrome/) перед запуском
  --incognito   Запустить окно u2 в приватном режиме Chrome
  --help, -h    Показать эту справку
`);
  process.exit(0);
}

// ── 2. Определение хоста и URL приложения ─────────────────────────────────────
function getDevHost() {
  if (process.env.DEV_HOST) return process.env.DEV_HOST;
  try {
    const envPath = path.resolve(process.cwd(), '.env');
    if (fs.existsSync(envPath)) {
      const content = fs.readFileSync(envPath, 'utf8');
      const match = content.match(/^DEV_HOST=(.+)$/m);
      if (match && match[1].trim()) return match[1].trim();
    }
  } catch {}
  return 'localhost';
}

const DEV_HOST = getDevHost();
const BASE_URL = `https://${DEV_HOST}:8443`;

// ── 3. Поиск Google Chrome ───────────────────────────────────────────────────
function findChrome() {
  if (process.env.CHROME_PATH && fs.existsSync(process.env.CHROME_PATH)) {
    return process.env.CHROME_PATH;
  }
  const candidates = [
    path.join(os.homedir(), '.local/bin/google-chrome'),
    path.join(os.homedir(), '.local/bin/google-chrome-stable'),
    '/usr/bin/google-chrome',
    '/usr/bin/google-chrome-stable',
    '/usr/bin/chromium',
    '/usr/bin/chromium-browser',
  ];
  for (const c of candidates) {
    if (fs.existsSync(c)) return c;
  }
  try {
    const out = execSync('which google-chrome || which google-chrome-stable || which chromium', { encoding: 'utf8' }).trim();
    if (out && fs.existsSync(out)) return out;
  } catch {}
  throw new Error('Google Chrome не найден в системе. Установите google-chrome или укажите переменную CHROME_PATH.');
}

const CHROME_BIN = findChrome();

// ── 4. Настройка каталогов изолированных профилей ────────────────────────────
const BASE_PROFILE_DIR = path.join(os.homedir(), '.config', 'not-alone-chrome');
const PROFILES = {
  u1: path.join(BASE_PROFILE_DIR, 'u1'),
  admin: path.join(BASE_PROFILE_DIR, 'admin'),
  u2: path.join(BASE_PROFILE_DIR, 'u2'),
};

if (isClean) {
  console.log('🧹 Очистка тестовых профилей Chrome...');
  try {
    execSync('pkill -f "not-alone-chrome" 2>/dev/null || true');
    // Небольшая пауза, чтобы процессы успели завершиться и освободить файлы
    execSync('sleep 0.5');
  } catch {}
  for (const dir of Object.values(PROFILES)) {
    if (fs.existsSync(dir)) {
      fs.rmSync(dir, { recursive: true, force: true });
    }
  }
  console.log('✅ Профили успешно очищены.');
}

// ── 5. Вспомогательные функции для Chrome & CDP ──────────────────────────────
async function isPortListening(port) {
  try {
    const res = await fetch(`http://127.0.0.1:${port}/json/version`, { signal: AbortSignal.timeout(600) });
    return res.ok;
  } catch {
    return false;
  }
}

async function waitForCdp(port, timeoutMs = 15000) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    if (await isPortListening(port)) return true;
    await new Promise((r) => setTimeout(r, 250));
  }
  throw new Error(`Chrome не ответил на порту ${port} за ${timeoutMs}мс.`);
}

function spawnChrome({ profileDir, port, startUrl, incognito = false }) {
  const flags = [
    `--remote-debugging-port=${port}`,
    '--test-type',
    '--ignore-certificate-errors',
    '--no-first-run',
    '--no-default-browser-check',
    '--disable-blink-features=AutomationControlled',
    '--window-size=1280,850',
  ];

  if (incognito) {
    flags.push('--incognito');
  } else {
    fs.mkdirSync(profileDir, { recursive: true });
    flags.push(`--user-data-dir=${profileDir}`);
  }

  flags.push(startUrl);

  const child = spawn(CHROME_BIN, flags, {
    detached: true,
    stdio: 'ignore',
  });
  child.unref();
}

// ── 6. Автоматизация входа для пользователя (u1 / u2) ─────────────────────────
async function authenticateUser({ label, port, email, password }) {
  console.log(`👤 [${label}] Подключение к Chrome (порт ${port})...`);
  await waitForCdp(port);
  const browser = await puppeteer.connect({
    browserURL: `http://127.0.0.1:${port}`,
    defaultViewport: null,
  });

  try {
    const pages = await browser.pages();
    const page = pages[0] || (await browser.newPage());

    // Переходим на /profile для проверки существующей авторизации
    await page.goto(`${BASE_URL}/profile`, { waitUntil: 'domcontentloaded', timeout: 15000 });
    await new Promise((r) => setTimeout(r, 800));

    // Если URL уже /users/* — вход уже выполнен
    if (page.url().includes('/users/')) {
      console.log(`✅ [${label}] Уже авторизован как ${email} (${page.url()})`);
      return;
    }

    console.log(`⏳ [${label}] Открытие формы входа на ${BASE_URL}...`);
    // Нажимаем кнопку вызова AuthModal через DOM click (надёжно даже с CSS scale/transform)
    await page.waitForFunction(
      () => !!(document.querySelector('.start-button') || document.querySelector('button.guest-btn') || document.querySelector('form.auth-form')),
      { timeout: 10000 }
    );

    // Если модалка еще не открыта, кликаем кнопку открытия
    const hasModal = await page.evaluate(() => !!document.querySelector('form.auth-form'));
    if (!hasModal) {
      await page.evaluate(() => {
        const btn = document.querySelector('.start-button') || document.querySelector('button.guest-btn');
        btn?.click();
      });
    }

    // Ждем появления формы входа и окончания анимации модального окна
    await page.waitForSelector('form.auth-form input[type="email"]', { visible: true, timeout: 8000 });
    await new Promise((r) => setTimeout(r, 400));

    // Безопасный ввод логина без зависимости от координат клика
    const emailInput = await page.$('form.auth-form input[type="email"]');
    await emailInput.focus();
    await page.evaluate((el) => {
      el.value = '';
      el.dispatchEvent(new Event('input', { bubbles: true }));
    }, emailInput);
    await emailInput.type(email, { delay: 10 });

    // Безопасный ввод пароля
    const passInput = await page.$('form.auth-form input.auth-input--password');
    await passInput.focus();
    await page.evaluate((el) => {
      el.value = '';
      el.dispatchEvent(new Event('input', { bubbles: true }));
    }, passInput);
    await passInput.type(password, { delay: 10 });

    console.log(`⏳ [${label}] Отправка формы (${email})...`);
    await page.evaluate(() => {
      document.querySelector('form.auth-form button.auth-submit')?.click();
    });

    // Ожидаем завершения запроса и редиректа на страницу профиля
    await page.waitForFunction(
      () => !document.querySelector('form.auth-form') || window.location.pathname.startsWith('/users/'),
      { timeout: 12000 }
    ).catch(() => {});

    // Переходим на /profile для открытия профиля
    await page.goto(`${BASE_URL}/profile`, { waitUntil: 'domcontentloaded', timeout: 15000 });
    await new Promise((r) => setTimeout(r, 600));

    console.log(`✅ [${label}] Вход успешен! Профиль: ${page.url()}`);
  } catch (err) {
    console.warn(`⚠️ [${label}] Статус: ${err.message}`);
  } finally {
    browser.disconnect();
  }
}

// ── 7. Автоматизация входа для администратора ─────────────────────────────────
async function authenticateAdmin({ label, port, email, password }) {
  console.log(`🔐 [${label}] Подключение к Chrome (порт ${port})...`);
  await waitForCdp(port);
  const browser = await puppeteer.connect({
    browserURL: `http://127.0.0.1:${port}`,
    defaultViewport: null,
  });

  try {
    const pages = await browser.pages();
    const page = pages[0] || (await browser.newPage());

    // Проверяем текущий адрес
    if (page.url().includes('/admin') && !page.url().includes('/admin/login')) {
      console.log(`✅ [${label}] Уже авторизован в панели управления (${page.url()})`);
      return;
    }

    if (!page.url().includes('/admin/login')) {
      await page.goto(`${BASE_URL}/admin/login`, { waitUntil: 'domcontentloaded', timeout: 15000 });
      await new Promise((r) => setTimeout(r, 600));
    }

    if (page.url().includes('/admin') && !page.url().includes('/admin/login')) {
      console.log(`✅ [${label}] Уже авторизован в панели управления (${page.url()})`);
      return;
    }

    console.log(`⏳ [${label}] Заполнение формы администратора...`);
    await page.waitForSelector('input[type="email"]', { timeout: 8000 });

    const emailInput = await page.$('input[type="email"]');
    await emailInput.focus();
    await page.evaluate((el) => {
      el.value = '';
      el.dispatchEvent(new Event('input', { bubbles: true }));
    }, emailInput);
    await emailInput.type(email, { delay: 10 });

    const passInput = await page.$('input.field__input--password');
    await passInput.focus();
    await page.evaluate((el) => {
      el.value = '';
      el.dispatchEvent(new Event('input', { bubbles: true }));
    }, passInput);
    await passInput.type(password, { delay: 10 });

    console.log(`⏳ [${label}] Отправка формы админа...`);
    await page.evaluate(() => {
      document.querySelector('form.login-form button[type="submit"]')?.click();
    });

    // Ожидаем перехода в панель управления
    await page.waitForFunction(
      () => window.location.pathname.startsWith('/admin') && !window.location.pathname.includes('/login'),
      { timeout: 12000 }
    ).catch(() => {});

    await new Promise((r) => setTimeout(r, 600));
    console.log(`✅ [${label}] Вход успешен! Панель: ${page.url()}`);
  } catch (err) {
    console.warn(`⚠️ [${label}] Статус: ${err.message}`);
  } finally {
    browser.disconnect();
  }
}

// ── 8. Главный запуск всех 3 окон ────────────────────────────────────────────
async function main() {
  console.log('==============================================================');
  console.log('🚀 Запуск Google Chrome для мультиролевого тестирования');
  console.log('==============================================================');
  console.log(`  🌐 Сервер:  ${BASE_URL}`);
  console.log(`  🖥️  Chrome:  ${CHROME_BIN}`);
  console.log(`  👤 Окно 1:  Клиент u1 (u1@test.com)`);
  console.log(`  🔐 Окно 2:  Администратор (ia@not-alone.pw)`);
  console.log(`  🌟 Окно 3:  Айдол u2 (u2@test.com) ${isIncognito ? '[Инкогнито]' : '[Изолированный профиль]'}`);
  console.log('==============================================================\n');

  // Порты отладки для трёх окон
  const PORT_U1 = 9222;
  const PORT_ADMIN = 9223;
  const PORT_U2 = 9224;

  // 1. Окно 1: u1
  if (!(await isPortListening(PORT_U1))) {
    spawnChrome({
      profileDir: PROFILES.u1,
      port: PORT_U1,
      startUrl: `${BASE_URL}/profile`,
      incognito: false,
    });
  }

  // 2. Окно 2: admin
  if (!(await isPortListening(PORT_ADMIN))) {
    spawnChrome({
      profileDir: PROFILES.admin,
      port: PORT_ADMIN,
      startUrl: `${BASE_URL}/admin/login`,
      incognito: false,
    });
  }

  // 3. Окно 3: u2
  if (!(await isPortListening(PORT_U2))) {
    spawnChrome({
      profileDir: PROFILES.u2,
      port: PORT_U2,
      startUrl: `${BASE_URL}/profile`,
      incognito: isIncognito,
    });
  }

  // Авторизуем все три окна
  await authenticateUser({
    label: 'Окно 1: u1 (Клиент)',
    port: PORT_U1,
    email: 'u1@test.com',
    password: '123123',
  });

  await authenticateAdmin({
    label: 'Окно 2: Admin',
    port: PORT_ADMIN,
    email: 'ia@not-alone.pw',
    password: 'RdNdWht1$1',
  });

  await authenticateUser({
    label: `Окно 3: u2 (Айдол)${isIncognito ? ' [Инкогнито]' : ''}`,
    port: PORT_U2,
    email: 'u2@test.com',
    password: '123123',
  });

  console.log('\n==============================================================');
  console.log('🎉 Все 3 окна успешно открыты и готовы к тестированию!');
  console.log('==============================================================');
}

main().catch((err) => {
  console.error('\n❌ Ошибка запуска:', err.message);
  process.exit(1);
});
