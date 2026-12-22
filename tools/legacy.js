// Génère js/legacy/ : copie des scripts pour les vieux Safari (iOS 12, iPad Air 1),
// qui ne connaissent pas ?. ?? et ??=. À relancer après chaque modif de js/ : npm run legacy
import { readFileSync, writeFileSync, mkdirSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { transformSync } from 'rolldown/experimental';

const root = fileURLToPath(new URL('..', import.meta.url));

// utils.js : module réservé aux tests, la page ne le charge pas
export const sources = () => readdirSync(root + 'js').filter(f => f.endsWith('.js') && f !== 'utils.js');

export function toLegacy(file) {
  const src = readFileSync(`${root}js/${file}`, 'utf8').replace(/\r\n/g, '\n');
  const r = transformSync(file, src, { target: 'safari12', sourceType: 'script' });
  if (r.errors.length) throw new Error(`${file} : ${r.errors[0].message}`);
  return `// Fichier généré par « npm run legacy » à partir de js/${file} : ne pas modifier\n${r.code}`;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  mkdirSync(root + 'js/legacy', { recursive: true });
  for (const f of sources()) writeFileSync(`${root}js/legacy/${f}`, toLegacy(f));
  console.log(`js/legacy : ${sources().length} fichiers générés`);
}
