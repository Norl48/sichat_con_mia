import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const src = path.resolve(__dirname, '../dist-widget/widget.js')
const dest = path.resolve(__dirname, '../../Backend/public/widget.js')

fs.copyFileSync(src, dest)
console.log(`Widget copiado a ${dest}`)
