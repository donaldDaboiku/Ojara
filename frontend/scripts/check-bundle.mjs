import { readdirSync, readFileSync } from 'node:fs'
import { gzipSync } from 'node:zlib'

const entry = readdirSync('dist/assets').find((name) => name.startsWith('index-') && name.endsWith('.js'))
if (!entry) {
  console.error('No initial JavaScript bundle was built.')
  process.exit(1)
}

const bytes = gzipSync(readFileSync(`dist/assets/${entry}`)).length
const limit = 300 * 1024
console.log(`${entry} ${bytes} bytes gzipped`)
if (bytes > limit) {
  console.error(`Initial JavaScript is over ${limit} bytes gzipped.`)
  process.exit(1)
}
