import { readdirSync, statSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

/**
 * Vite warns about JS chunks above 500 kB after minification. Keep the gate
 * strict: route chunks plus the manual vendor groups (see vite.config.ts) must
 * stay below the limit, otherwise a new dependency would silently regress the
 * initial payload. The threshold matches Vite's 500 kB default.
 */
const LIMIT_BYTES = 500_000
const assetsDir = path.resolve(
  path.dirname(fileURLToPath(import.meta.url)),
  '..',
  'dist',
  'assets',
)

let files

try {
  files = readdirSync(assetsDir).filter((name) => name.endsWith('.js'))
} catch {
  console.error(`bundle check: ${assetsDir} is missing; run vite build first`)
  process.exit(1)
}

const sized = files
  .map((name) => ({ name, bytes: statSync(path.join(assetsDir, name)).size }))
  .sort((left, right) => right.bytes - left.bytes)

if (sized.length === 0) {
  console.error('bundle check: no JS chunks found')
  process.exit(1)
}

const oversized = sized.filter((file) => file.bytes > LIMIT_BYTES)

if (oversized.length > 0) {
  console.error(
    `bundle check: ${oversized.length} chunk(s) exceed ${LIMIT_BYTES} bytes:`,
  )

  for (const file of oversized) {
    console.error(`  ${file.name} — ${file.bytes} bytes`)
  }

  process.exit(1)
}

const largest = sized[0]
console.log(
  `bundle check: ${sized.length} JS chunks, largest ${largest.name} (${largest.bytes} bytes)`,
)
