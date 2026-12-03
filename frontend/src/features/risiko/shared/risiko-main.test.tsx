import { describe, expect, it } from 'vitest'
import { render } from 'vitest-browser-react'
import '@/styles/index.css'
import { RisikoMain } from './risiko-main'

describe('RisikoMain', () => {
  it('merentang penuh 100% tanpa pembatas max-w-7xl pada layar desktop 1440px', async () => {
    const screen = await render(
      <div style={{ width: '1440px' }} className='flex flex-col'>
        <RisikoMain data-testid='risiko-main'>
          <div data-testid='inner-card' className='w-full border p-4'>
            Konten Formulir Risiko
          </div>
        </RisikoMain>
      </div>
    )

    const mainEl = screen.getByTestId('risiko-main').element()
    expect(mainEl.className).toContain('w-full')
    expect(mainEl.className).toContain('min-w-0')
    expect(mainEl.className).not.toContain('max-w-7xl')
    expect(Math.round(mainEl.getBoundingClientRect().width)).toBe(1440)
  })

  it('menjaga tabel lebar tetap scroll internal dan tidak melebarkan halaman pada layar mobile 375px', async () => {
    const screen = await render(
      <div style={{ width: '375px' }} className='flex flex-col'>
        <RisikoMain data-testid='risiko-main-mobile'>
          <div className='max-w-full overflow-x-auto'>
            <div style={{ width: '1600px' }}>Tabel Lebar</div>
          </div>
        </RisikoMain>
      </div>
    )

    const mainEl = screen.getByTestId('risiko-main-mobile').element()
    expect(Math.round(mainEl.getBoundingClientRect().width)).toBe(375)
  })
})
