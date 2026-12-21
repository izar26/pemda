import { preview } from 'vite'
import { strict as assert } from 'node:assert'
import { spawn, execFileSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { once } from 'node:events'
import {
  mkdtempSync,
  mkdirSync,
  readFileSync,
  existsSync,
  writeFileSync,
  rmSync,
} from 'node:fs'
import { createServer } from 'node:net'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { DatabaseSync } from 'node:sqlite'
import { chromium } from 'playwright'

const tmp = mkdtempSync(join(tmpdir(), 'pemda-annual-'))
const dbFile = join(tmp, 'annual.sqlite')
const output = 'annual-results'
mkdirSync(output, { recursive: true })
const env = {
  ...process.env,
  APP_ENV: 'testing',
  APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_CONFIG_CACHE: join(tmp, 'config.php'),
  ANNUAL_DB: dbFile,
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: dbFile,
  DB_URL: '',
  CACHE_STORE: 'array',
  SESSION_DRIVER: 'array',
  PULSE_ENABLED: 'false',
  TURNSTILE_ENABLED: 'false',
  MAIL_MAILER: 'array',
  QUEUE_CONNECTION: 'sync',
  BCRYPT_ROUNDS: '4',
}
const options = { cwd: '../backend', env, stdio: 'inherit' }
const results = [],
  requests = [],
  pages = [],
  errors = []
let php, web, browser, db
const check = async (name, fn) => {
  try {
    await fn()
    results.push('PASS ' + name)
    console.log(results.at(-1))
  } catch (e) {
    results.push('FAIL ' + name + ' ' + e.message)
    throw e
  }
}
async function session(user) {
  const ctx = await browser.newContext({ baseURL: web.resolvedUrls.local[0] })
  await ctx.route('**/*', (route) =>
    new URL(route.request().url()).origin ===
    new URL(web.resolvedUrls.local[0]).origin
      ? route.continue()
      : route.abort()
  )
  await ctx.tracing.start({ screenshots: true, snapshots: true })
  const p = await ctx.newPage()
  pages.push(p)
  p.setDefaultTimeout(20000)
  p.on('pageerror', (e) => errors.push(e.message))
  p.on('response', (r) => {
    const path = new URL(r.url()).pathname
    if (!path.startsWith('/api/')) return
    requests.push([user, r.request().method(), path, r.status()].join(' '))
    if (
      r.status() >= 400 &&
      !(path.endsWith('/identifikasi-opd/header') && r.status() === 409)
    )
      errors.push(requests.at(-1))
  })
  await p.goto('/sign-in')
  await p.locator('[name=identifier]').fill(user + '@example.test')
  await p.locator('[name=password]').fill('password')
  await p.locator('button[type=submit]').click()
  await p.waitForURL((url) => url.pathname !== '/sign-in')
  return p
}
try {
  writeFileSync(dbFile, '')
  execFileSync(
    'php',
    ['artisan', 'migrate', '--quiet', '--no-interaction'],
    options
  )
  execFileSync('php', ['tests/Annual/fixture.php'], options)
  db = new DatabaseSync(dbFile, { readOnly: true })
  const socket = createServer().listen(0, '127.0.0.1')
  await once(socket, 'listening')
  const host = '127.0.0.1:' + socket.address().port
  socket.close()
  await once(socket, 'close')
  php = spawn('php', ['-S', host, 'tests/Annual/fixture.php'], {
    ...options,
    stdio: 'ignore',
  })
  web = await preview({
    configFile: false,
    preview: {
      host: '127.0.0.1',
      proxy: { '/api': { target: 'http://' + host, changeOrigin: true } },
    },
  })
  browser = await chromium.launch()
  const [op, superuser] = await Promise.all([
    session('operator'),
    session('super'),
  ])
  const active = () =>
    db
      .prepare(
        "select id,tahun_penilaian from periode_penilaians where status='aktif'"
      )
      .all()
  const original = active()[0]
  await check('Pemantauan 2025 mengikuti jadwal 2026 dan menyimpan nihil di tahun evaluasi', async () => {
    await op.goto('/pemantauan/pengendalian')
    await op.getByText(/Jadwal pemantauan telah berakhir/).waitFor()
    await op.getByText(/Evaluasi 2025/).waitFor()
    await superuser.goto('/perencanaan/periode')
    await superuser.getByText(/Pemantauan 2025 ·/).click()
    await superuser.getByLabel('Perpanjang sampai').fill('2026-06-30')
    await superuser.getByLabel('Alasan',{exact:true}).fill('Reviu semester pertama')
    const extension=superuser.waitForResponse(r=>r.url().endsWith('/monitoring') && r.request().method()==='PATCH')
    await superuser.getByRole('button',{name:'Perpanjang',exact:true}).click()
    assert.equal((await extension).status(),200)
    await op.goto('/pemantauan/kejadian-risiko')
    await op.getByText(/Jadwal pemantauan diperpanjang/).waitFor()
    const response=op.waitForResponse(r=>r.url().endsWith('/kejadian-risiko/confirm-nihil'))
    await op.getByRole('button',{name:/Konfirmasi Status Nihil/i}).click()
    const result=await response
    assert.equal(result.status(),200)
    assert.equal(result.request().headers()['x-periode-id'],original.id)
    assert.equal(db.prepare('select tahun_penilaian from status_kejadian_risiko_opds s join periode_penilaians p on p.id=s.periode_penilaian_id where is_nihil=1').get().tahun_penilaian,2025)
  })
  const snapshot = () =>
    [
      'auditor_opd_assignments',
      'tujuan_penilaians',
      'sasaran_penilaians',
      'indikator_penilaians',
      'pengajuan_penilaian_risikos',
      'identifikasi_risiko_opds',
      'identifikasi_risiko_opd_items',
    ].map((t) => db.prepare('select * from ' + t + ' order by id').all())
  await check(
    'Halaman tujuan mengikuti tahun aktif tanpa pemilih tahun lokal',
    async () => {
      await op.goto('/perencanaan/tujuan')
      await op.getByText('Penanda A 2026', { exact: false }).first().waitFor()
      assert.equal(await op.getByLabel('Tahun penilaian', { exact: false }).count(), 0)
      const visible = (await op.locator('body').innerText()).match(/Penanda [ABC] \d{4}/g)
      assert.deepEqual([...new Set(visible)], ['Penanda A 2026'])
      await superuser.goto('/perencanaan/tujuan')
      await superuser.getByRole('button', { name: 'Salin dari Tahun Lain' }).click()
      await superuser.getByRole('dialog', { name: 'Salin dari Tahun Lain' }).waitFor()
      await superuser.keyboard.press('Escape')
    }
  )
  await check(
    'Simpan Form 3B tahun aktif hanya mengubah data 2026',
    async () => {
      await op.goto('/risiko/identifikasi-opd')
      const identities = () =>
        db
          .prepare(
            'select periode_penilaian_id,singkatan_opd from identifikasi_risiko_opds order by id'
          )
          .all()
      const expected = identities()
      expected.find(
        (x) => x.periode_penilaian_id === original.id
      ).singkatan_opd = 'DINAS'
      await op.getByPlaceholder('PUTR').fill('DINAS')
      assert.equal(await op.getByLabel('Tahun yang dilihat').count(), 0)
      const saved = op.waitForResponse((r) =>
        r.url().endsWith('/identifikasi-opd/header')
      )
      await op.getByRole('button', { name: 'Simpan', exact: true }).click()
      assert((await saved).ok())
      assert.deepEqual(identities(), expected)
      await op.reload()
    }
  )
  await check(
    'Operator membuka Form 3B dan mengubah singkatan tanpa menyimpan',
    async () => {
      await op.getByPlaceholder('PUTR').fill('UJILAMA')
      await op.getByRole('button', { name: 'Simpan', exact: true }).waitFor()
    }
  )
  const before = snapshot()
  const admin = await session('admin')
  await check(
    'Administrator tanpa izin paksa diblokir selama review',
    async () => {
      await admin.goto('/perencanaan/periode')
      await admin
        .getByRole('row')
        .filter({ hasText: '2027' })
        .getByText('Aktifkan', { exact: true })
        .click()
      await admin.getByText(/Selesaikan pengajuan atau hubungi/).waitFor()
      assert.equal(
        await admin
          .getByRole('alertdialog')
          .getByRole('button', { name: /Aktifkan/ })
          .count(),
        0
      )
      assert.deepEqual(active(), [original])
      await admin.keyboard.press('Escape')
    }
  )
  await check(
    'Superadmin mengaktifkan 2027 dengan pengajuan berjalan dan alasan wajib',
    async () => {
      await superuser.goto('/perencanaan/periode')
      await superuser
        .getByRole('row')
        .filter({ hasText: '2027' })
        .getByText('Aktifkan', { exact: true })
        .click()
      const confirm = superuser.getByRole('button', {
        name: 'Aktifkan secara paksa',
      })
      await confirm.waitFor()
      assert(await confirm.isDisabled())
      await superuser
        .getByLabel('Alasan aktivasi paksa')
        .fill('Simulasi tahunan')
      await superuser.getByLabel(/Saya memahami/).check()
      const response = superuser.waitForResponse((r) =>
        r.url().endsWith('/switch-tahun')
      )
      await confirm.click()
      assert.equal((await response).status(), 200)
      assert.deepEqual(
        active().map((x) => x.tahun_penilaian),
        [2027]
      )
      assert.equal(
        db
          .prepare(
            "select count(*) n from audit_logs where action='periode.override_tahun' and auditable_id=?"
          )
          .get(active()[0].id).n,
        1
      )
    }
  )
  await check(
    'Simpan dari tab lama ditolak 409 dan pengguna mendapat peringatan',
    async () => {
      const response = op.waitForResponse((r) =>
        r.url().endsWith('/identifikasi-opd/header')
      )
      await op.getByRole('button', { name: 'Simpan', exact: true }).click()
      const res = await response
      assert.equal(res.request().headers()['x-periode-id'], original.id)
      assert.equal(res.status(), 409)
      await op
        .getByText(/Tahun aktif berubah/)
        .first()
        .waitFor()
    }
  )
  await check(
    'Data risiko, tujuan dan pengajuan tidak berubah di semua tahun',
    () => assert.deepEqual(snapshot(), before)
  )
  await check(
    'Setelah muat ulang, operator melihat tujuan 2027 saja',
    async () => {
      await op.goto('/perencanaan/tujuan')
      await op.getByText('Penanda A 2027', { exact: false }).first().waitFor()
      assert.doesNotMatch(
        await op.locator('body').innerText(),
        /Penanda A 202[56]/
      )
    }
  )
  await check(
    'Administrator kembali ke 2026 tanpa override dan histori tetap utuh',
    async () => {
      await admin.goto('/perencanaan/periode')
      await admin
        .getByRole('row')
        .filter({ hasText: '2026' })
        .getByText('Aktifkan', { exact: true })
        .click()
      const response = admin.waitForResponse((r) =>
        r.url().endsWith('/switch-tahun')
      )
      await admin
        .getByRole('alertdialog')
        .getByRole('button', { name: 'Aktifkan', exact: true })
        .click()
      const result = await response
      assert.equal(result.status(), 200)
      assert(!result.request().postDataJSON().override)
      assert.deepEqual(active(), [original])
      assert.deepEqual(snapshot(), before)
      await op.goto('/risiko/identifikasi-opd')
      await op.locator('input[placeholder="PUTR"][value="DINAS"]').waitFor()
    }
  )
  await check('Tidak ada galat server atau browser', () =>
    assert.deepEqual(errors, [])
  )
} catch (e) {
  process.exitCode = 1
  errors.push(String(e))
  console.error(e)
  for (const [i, p] of pages.entries()) {
    console.error(
      (
        await p
          .locator('body')
          .innerText()
          .catch(() => '')
      ).slice(-760)
    )
    await p.screenshot({ path: output + '/' + i + '.png' }).catch(() => {})
    await p
      .context()
      .tracing.stop({ path: output + '/' + i + '.zip' })
      .catch(() => {})
  }
} finally {
  const log = output + '/backend.log'
  const backend = existsSync(log) ? readFileSync(log, 'utf8') : ''
  const report = [backend, ...results, ...errors, '', 'API', ...requests]
    .join('\n')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
  writeFileSync(
    output + '/index.html',
    '<!doctype html><meta charset="utf-8"><style>body{font:16px system-ui;margin:4%}pre{white-space:pre-wrap;line-height:1.6;background:#f4f7fb;padding:2em}</style><h1>PEMDA · Uji tahunan</h1><pre>' +
      report +
      '</pre>'
  )
  await browser?.close()
  await web?.close()
  php?.kill()
  db?.close()
  rmSync(tmp, { recursive: true, force: true })
}
