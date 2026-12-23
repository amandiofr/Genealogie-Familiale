// Vérifie que les textes de la base (noms, titres, lieux, récits…) sont échappés avant d'être
// insérés dans du HTML. Le test lit les fichiers js/ : il signale le fichier et la ligne à corriger.
import { describe, it, expect } from 'vitest';
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { parseAst } from 'vite';

const dossier = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../js');

// Champs saisis librement par les utilisateurs, et fonctions ou variables qui en renvoient
const CHAMPS = /^(prenom|nom|nom_naiss|titre|title|lieu|lieu_naiss|lieu_deces|profession|biographie|contenu|description|ingredients|auteur|legende|notes|role|email|login|marque|modele|couleur|personnes_noms|date_anec|date_tresor|date_recette|nom_approx|nom_normalise|prenom_a|prenom_b|nom_a|nom_b|parent_prenom|parent_nom|owner_prenom|owner_nom|element_name|path|stack|message)$/;
const FONCTIONS = /^(fullName|initials|fmtNom)$/;
const SURES = /^(encodeHTML|encodeLignes|encodeURIComponent|T|parseFloat|parseInt)$/;

function fautes(code) {
  const ast = parseAst(code);
  const ligne = pos => code.slice(0, pos).split('\n').length;
  const trouvees = [];

  // Cherche dans une expression un champ libre qui n'est pas passé par encodeHTML
  function libre(n) {
    if (!n || typeof n !== 'object') return null;
    if (Array.isArray(n)) { for (const x of n) { const r = libre(x); if (r) return r; } return null; }
    switch (n.type) {
      case 'ChainExpression': return libre(n.expression);
      case 'ParenthesizedExpression': return libre(n.expression);
      case 'CallExpression': {
        const nom = n.callee.name;
        if (SURES.test(nom)) return null;
        if (FONCTIONS.test(nom)) return nom + '()';
        // liste.map(x => …) : seul compte ce que renvoie la fonction
        if (/^(map|forEach)$/.test(n.callee.property?.name)) return libre(n.arguments[0]?.body);
        return libre(n.callee.object) || libre(n.arguments);
      }
      case 'MemberExpression':
        if (!n.computed && CHAMPS.test(n.property.name)) return n.property.name;
        return null;
      case 'ConditionalExpression': return libre(n.consequent) || libre(n.alternate); // pas la condition
      case 'LogicalExpression': return n.operator === '&&' ? libre(n.right) : libre(n.left) || libre(n.right);
      case 'BinaryExpression': return n.operator === '+' ? libre(n.left) || libre(n.right) : null;
      case 'TemplateLiteral': return estHTML(n) ? null : libre(n.expressions); // vérifié à part
      case 'ArrayExpression': return libre(n.elements);
      default: return null;
    }
  }
  const estHTML = n => n.quasis.some(q => /<\/?[a-zA-Z!]/.test(q.value.raw));

  (function parcours(n) {
    if (!n || typeof n !== 'object') return;
    if (Array.isArray(n)) { n.forEach(parcours); return; }
    if (n.type === 'TemplateLiteral' && estHTML(n)) {
      n.expressions.forEach(e => { const r = libre(e); if (r) trouvees.push(`ligne ${ligne(e.start)} : ${r}`); });
    }
    for (const k in n) if (typeof n[k] === 'object') parcours(n[k]);
  })(ast);
  return trouvees;
}

describe('échappement des textes', () => {
  it('le contrôle repère un oubli', () => {
    expect(fautes('x = `<b>${p.prenom}</b>`')).toHaveLength(1);
    expect(fautes('x = `<b title="${e?.titre||\'\'}">${fullName(p)}</b>`')).toHaveLength(2);
    expect(fautes('x = `<b>${encodeHTML(p.prenom)}</b>`')).toHaveLength(0);
  });

  const fichiers = readdirSync(dossier).filter(f => f.endsWith('.js'));
  it.each(fichiers)('%s', f => {
    expect(fautes(readFileSync(path.join(dossier, f), 'utf8'))).toEqual([]);
  });
});
