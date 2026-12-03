import { readFileSync, readdirSync } from 'node:fs'
import { join } from 'node:path'
import { expect, it } from 'vitest'
import { CONTACT_EMAIL } from '../lib/contact'

// The site used to send people to an address on a domain AYOS does not own.
it('shows one contact address, on the AYOS domain', () => {
  const pages = readdirSync('src', { recursive: true, encoding: 'utf8' }).filter((name) => /\.tsx?$/.test(name) && !/\.test\./.test(name))
  const addresses = pages.flatMap((name) => readFileSync(join('src', name), 'utf8').match(/[\w.-]+@ayos[\w.-]*\.\w+/g)?.map((address) => `${name}: ${address}`) ?? [])

  expect(CONTACT_EMAIL).toBe('hello@ayosofficial.com')
  expect(addresses).toEqual([`${join('lib', 'contact.ts')}: hello@ayosofficial.com`])
})
