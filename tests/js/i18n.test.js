// Vérifie que chaque texte de l'interface existe dans les 9 langues, avec les mêmes emplacements ({0}, {name}…)
import { describe, it, expect } from 'vitest';
import { readFileSync, readdirSync } from 'node:fs';
import vm from 'node:vm';

const racine = new URL('../../', import.meta.url);
const source = readFileSync(new URL('js/i18n.js', racine), 'utf8');
const LANGS = vm.runInNewContext(source.slice(0, source.indexOf('let currentLang')).replace('const LANGS', 'LANGS') + ';LANGS', {});
const cles = Object.keys(LANGS.fr).sort();
const emplacements = t => (String(t).match(/\{\w+\}/g) || []).sort().join();

describe('textes de l\'interface', () => {
  it('9 langues', () => expect(Object.keys(LANGS)).toHaveLength(9));

  it.each(Object.keys(LANGS))('%s : mêmes textes que le français', langue => {
    expect(Object.keys(LANGS[langue]).sort()).toEqual(cles);
    for (const c of cles) expect(emplacements(LANGS[langue][c]), c).toBe(emplacements(LANGS.fr[c]));
  });

  it('chaque T(\'…\') du code est défini', () => {
    const js = readdirSync(new URL('js/', racine)).filter(f => f.endsWith('.js'));
    for (const f of js) {
      const code = readFileSync(new URL(`js/${f}`, racine), 'utf8');
      for (const [, cle] of code.matchAll(/\bT\(\s*'([^']+)'\s*\)/g)) expect(cles, `${f} : ${cle}`).toContain(cle);
    }
  });

  it('page de connexion : mêmes langues, textes complets', () => {
    const html = readFileSync(new URL('login.html', racine), 'utf8');
    const debut = html.indexOf('const TEXTES = {');
    const textes = vm.runInNewContext('(' + html.slice(debut + 15, html.indexOf('\n};', debut) + 2) + ')', {});
    expect(Object.keys(textes).sort()).toEqual(Object.keys(LANGS).sort());
    for (const l in textes) {
      expect(Object.keys(textes[l]), l).toEqual(Object.keys(textes.fr));
      expect(textes[l].titre, l).toBe(LANGS[l].site_title);
    }
  });
});
