import { mount } from 'svelte'
import './app.css'
import App from './App.svelte'

console.log(
  '%c🦝 [watch]Bär%c\nDer Waschbär ist wach. Guten Tag, neugieriger Entdecker :)',
  'font-weight: 700; font-size: 14px;',
  'font-weight: 400;'
)

const app = mount(App, {
  target: document.getElementById('app')!,
})

export default app
