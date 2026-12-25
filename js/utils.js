// ══════════════════════════════════════════════════════════════
//  Pure utility functions — also exported for testing
// ══════════════════════════════════════════════════════════════

export function fmtDate(d) {
  if (!d) return null;
  const p = d.split('-');
  return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d;
}

// Nom de famille affiché toujours pareil : initiale en majuscule pour chaque nom
// (« lopes da SILVA-ferreira » → « Lopes da Silva-Ferreira »), particules en minuscules.
const NOM_PARTICULES = new Set(['de','da','do','das','dos','e','d','di','du','des','del','della','van','von','der','den','y']);
export function fmtNom(s) {
  if (!s) return s || '';
  return String(s).trim().replace(/\s+/g, ' ').toLowerCase().split(' ').map(w => {
    if (NOM_PARTICULES.has(w)) return w;
    const m = w.match(/^(d['’])(.+)$/);
    const cap = x => x.replace(/(^|[-'’])(\p{L})/gu, (_, a, b) => a + b.toUpperCase());
    return m ? m[1] + cap(m[2]) : cap(w);
  }).join(' ');
}

export function fullName(p) { return p.prenom + ' ' + fmtNom(p.nom); }

export function initials(p) { return ((p.prenom || '')[0] || '') + (fmtNom(p.nom)[0] || '').toUpperCase(); }

export function encodeHTML(s) {
  return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

export function encodeLignes(s) { return encodeHTML(s || '').replace(/\n/g, '<br>'); }

export function calcAge(p) {
  if (!p.naissance || (isDeceased(p) && !p.deces)) return null;
  const auj = new Date();
  const [a1, m1, j1] = p.naissance.split('-').map(Number);
  const [a2, m2, j2] = p.deces ? p.deces.split('-').map(Number) : [auj.getFullYear(), auj.getMonth() + 1, auj.getDate()];
  return a2 - a1 - (m2 < m1 || (m2 === m1 && j2 < j1) ? 1 : 0);
}

export function isDeceased(p) {
  return !!(p.deces || p.vivant === 0 || p.vivant === '0');
}

export function sortByBirth(people) {
  return [...people].sort((a, b) =>
    (a.naissance || '') < (b.naissance || '') ? -1
    : (a.naissance || '') > (b.naissance || '') ? 1
    : a.id - b.id
  );
}
