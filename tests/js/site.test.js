// Teste le code du site lui-même : init.js, list.js et reactions.js sont chargés tels quels,
// avec une page factice (aucun navigateur, aucun serveur).
import { describe, it, expect, beforeEach } from 'vitest';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import * as utils from '../../js/utils.js';

const lire = f => readFileSync(new URL(`../../js/${f}`, import.meta.url), 'utf8');

// Élément de page qui accepte tout (style, classList, addEventListener…)
const factice = () => new Proxy(function () {}, {
  get: (o, k) => k in o ? o[k] : k === Symbol.toPrimitive ? () => '' : factice(),
  set: (o, k, v) => { o[k] = v; return true; },
  apply: () => factice(),
});

function site(...fichiers) { return siteSur({}, ...fichiers); }
function siteSur(appareil, ...fichiers) {
  const page = {
    document: factice(), localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    navigator: {}, history: { replaceState() {} }, location: { pathname: '/', search: '', hash: '' },
    matchMedia: () => ({ matches: false }), addEventListener() {}, console, setTimeout, clearTimeout, URL, URLSearchParams,
    FormData: class { constructor() { this.champs = []; } append(...c) { this.champs.push(c); } },
    btoa, unescape, ...appareil,
  };
  page.window = page;
  vm.createContext(page);
  for (const f of ['i18n.js', 'init.js', ...fichiers]) vm.runInContext(lire(f), page, { filename: f });
  return { ...page, faire: code => vm.runInContext(code, page), page };
}

const lien = (personne_a, personne_b, type) => ({ personne_a, personne_b, type });
const trier = s => [...s].sort((a, b) => a - b);

describe('copies de js/utils.js', () => {
  const { page } = site();
  it('fmtNom, calcAge et isDeceased donnent le même résultat que celles du site', () => {
    for (const nom of ['lopes da SILVA-ferreira', "d'ALMEIDA", 'DOS santos', '', null]) expect(page.fmtNom(nom)).toBe(utils.fmtNom(nom));
    for (const p of [{ naissance: '1950-12-24' }, { naissance: '1950-01-01', deces: '2000-01-01' }, { naissance: '1890-01-01', vivant: 0 }, {}]) {
      expect(page.calcAge(p)).toBe(utils.calcAge(p));
      expect(page.isDeceased(p)).toBe(utils.isDeceased(p));
    }
  });
});

describe('personnes affichées dans un arbre', () => {
  // 1+2 → 3 ; 3 marié à 4 ; 4 a un enfant (5) d'une autre union ; 3+4 → 6 ; 6 fiancé à 7 ; 7 a un enfant (8), marié à 9
  const liens = [lien(1, 2, 'conjoint'), lien(1, 3, 'parent_enfant'), lien(3, 4, 'conjoint'), lien(4, 5, 'parent_enfant'),
    lien(3, 6, 'parent_enfant'), lien(7, 6, 'fiancailles'), lien(7, 8, 'parent_enfant'), lien(8, 9, 'conjoint')];
  let s;
  beforeEach(() => {
    s = site();
    s.faire(`_allLiens = ${JSON.stringify(liens)}; _arbres = [{id:'c_1', membres:[1,2,3,6]}]; _currentArbreId = 'c_1';`);
  });

  it('ajoute conjoints, fiancés et leurs enfants, mais pas plus loin', () => {
    s.page._applyArbre();
    expect(trier(s.faire('_currentMembers'))).toEqual([1, 2, 3, 4, 5, 6, 7, 8]);
    expect(s.page.inCurrentTreeDirect(4)).toBe(false);
    expect(s.page.inCurrentTreeDirect('6')).toBe(true);
  });
  it('ne s\'élargit pas quand on recalcule', () => {
    for (let i = 0; i < 4; i++) s.page._applyArbre();
    expect(s.faire('_currentMembers.size')).toBe(8);
  });
  it('se limite au sous-arbre choisi', () => {
    s.faire('_subtreeRootId = 6');
    s.page._applyArbre();
    expect(trier(s.faire('_directMembersSet'))).toEqual([6, 7, 8]);
    expect(s.page.inCurrentTreeDirect(1)).toBe(false);
  });
  it('montre tout le monde sans arbre', () => {
    s.faire('_currentArbreId = null; _arbres = []');
    s.page._applyArbre();
    expect(s.page.inCurrentTree(99) && s.page.inCurrentTreeDirect(99)).toBe(true);
  });
});

describe('sens d\'un lien choisi dans un formulaire', () => {
  const { page } = site('list.js');
  it('place le parent en premier', () => {
    expect(page._sensLien('parent_enfant_a', null, '5')).toEqual({ type: 'parent_enfant', personne_a: null, personne_b: '5' });
    expect(page._sensLien('parent_enfant_b', null, '5')).toEqual({ type: 'parent_enfant', personne_a: '5', personne_b: null });
    expect(page._sensLien('conjoint', 3, '5')).toEqual({ type: 'conjoint', personne_a: 3, personne_b: '5' });
  });
});

describe('appels au serveur', () => {
  const reponse = (status, texte) => async () => ({ status, ok: status < 400, json: async () => JSON.parse(texte) });

  it('explique une réponse illisible ou une photo refusée par le serveur', async () => {
    const { page } = site();
    page.fetch = reponse(500, '<br>Fatal error');
    await expect(page.api('GET', 'x')).rejects.toThrow(page.T('err_serveur'));
    page.fetch = reponse(413, '<html>');
    await expect(page.api('POST', 'x')).rejects.toThrow(page.T('err_photo_trop_grosse'));
    page.fetch = reponse(409, '{"error":"Déjà pris"}');
    await expect(page.api('POST', 'x')).rejects.toThrow('Déjà pris');
  });
  it('n\'envoie que les photos restantes après un échec', async () => {
    const s = site(), envois = [];
    let panne = true;
    s.page.fetch = async (url, o) => {
      const photo = o.body.champs[0][1];
      envois.push(photo);
      return photo === 'b' && panne ? { status: 413, ok: false, json: async () => ({ error: 'trop' }) } : { status: 200, ok: true, json: async () => ({}) };
    };
    s.faire("_photosChoisies = ['a','b','c']");
    await expect(s.page.envoyerPhotos('x')).rejects.toThrow('trop');
    panne = false;
    await s.page.envoyerPhotos('x', { legende: 'été' });
    expect(envois).toEqual(['a', 'b', 'b', 'c']);
  });
  it('oublie les photos choisies dans un formulaire abandonné', () => {
    const s = site();
    s.faire("_photosChoisies = ['a']");
    expect(s.page.zonePhotos()).toContain('type="file"');
    expect(s.faire('_photosChoisies.length')).toBe(0);
  });
});

describe('champ de date', () => {
  // Champ de saisie : on y ajoute les caractères un par un, comme au clavier
  const champ = (valeur = '') => ({
    value: valeur, defaultValue: valeur, dataset: {}, focus() { this.actif = true; },
    get selectionStart() { return this.value.length; },
    classList: { remove() {}, toggle() {} },
  });
  const taper = (page, el, texte) => { for (const c of texte) { el.value += c; page.saisieDate(el); } return el.value; };

  it('lit jour/mois/année, quelle que soit la langue du site', () => {
    const s = site();
    for (const langue of ['fr', 'pt', 'en', 'fa']) {
      s.faire(`currentLang = '${langue}'`);
      for (const t of ['26/12/1936', '26.12.1936', '26-12-1936', '26121936', ' 26/12/1936 ', '۲۶/۱۲/۱۹۳۶', '٢٦١٢١٩٣٦']) expect(s.page.dateISO(t), t).toBe('1936-12-26');
    }
    expect(s.page.dateISO('3/2/1930')).toBe('1930-02-03');
    expect(s.page.dateISO('29/02/2000')).toBe('2000-02-29');
    expect(s.page.dateISO('')).toBe('');
  });
  it('refuse le format américain, les dates impossibles ou incomplètes', () => {
    const { page } = site();
    for (const t of ['12/26/1936', '31/04/1950', '29/02/1900', '00/01/1950', '26/12/36', '26/12', '1936', '26/12/0036', 'abc']) expect(page.dateISO(t), t).toBeNull();
  });
  it('ajoute les barres pendant la frappe', () => {
    const { page } = site();
    for (const t of ['26121936', '26/12/1936', '26.12.1936']) expect(taper(page, champ(), t), t).toBe('26/12/1936');
    expect(taper(page, champ(), '3/12/1936')).toBe('3/12/1936');
  });
  it('n\'ajoute pas de barre quand on efface', () => {
    const { page } = site();
    const el = champ('26/12/1936');
    for (let i = 9; i >= 0; i--) {
      el.value = el.value.slice(0, i);
      page.saisieDate(el);
      expect(el.value).toBe('26/12/1936'.slice(0, i));
    }
  });
  it('garde la date enregistrée à l\'ouverture du formulaire', () => {
    const { page } = site();
    expect(page.champDate('x', '1936-12-26')).toContain('value="26/12/1936"');
    for (const vide of [undefined, null, '', '0000-00-00']) expect(page.champDate('x', vide)).toContain('value=""');
  });
  it('bloque l\'enregistrement d\'une date mal écrite au lieu de l\'effacer', () => {
    const s = site(), messages = [];
    const els = { a: champ('26121936'), b: champ('12/26/1936') };
    s.page.toast = m => messages.push(m);
    s.page.document.getElementById = id => els[id];
    expect(s.page.datesOk('a', 'b')).toBe(false);
    expect(messages).toEqual([s.page.T('err_date')]);
    expect(els.b.actif).toBe(true);
    els.b.value = '';
    expect(s.page.datesOk('a', 'b')).toBe(true);
    expect([els.a.value, s.page.lireDate('a'), s.page.lireDate('b')]).toEqual(['26/12/1936', '1936-12-26', null]);
  });
  it('aucun formulaire ne laisse le navigateur choisir l\'ordre jour/mois', () => {
    for (const f of ['list.js', 'events.js', 'autos.js', 'tresors.js', 'recettes.js', 'admin.js', 'timeline.js', 'carte.js']) expect(lire(f), f).not.toMatch(/type=["']date/);
  });
});

describe('traduction', () => {
  it('garde les paragraphes et les caractères spéciaux', async () => {
    const s = site('translate.js');
    let recu;
    s.page.api = async (m, u, corps) => {
      recu = corps.text;
      // Google rend le HTML, le serveur décode les entités
      return { translation: corps.text.replace('un', 'one').replace(/<br>/g, ' <br> ').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&') };
    };
    expect(await s.page.translateText('un & <2>\n\ndeux "Tel quel"\r\ntrois')).toBe('one & <2>\n\ndeux "Tel quel"\ntrois');
    expect(recu).not.toContain('\n');
  });
});

describe('télévision', () => {
  const appareil = (userAgent, tactile) => siteSur({ navigator: { userAgent }, scrollY: 0, matchMedia: r => ({ matches: tactile && r.includes('coarse') }) });
  it('reconnaît un Android sans pointeur tactile, et rien d’autre', () => {
    expect(appareil('Mozilla/5.0 (Linux; Android 11; SHIELD Android TV; wv)', false).faire('_isTele')).toBe(true);
    expect(appareil('Mozilla/5.0 (Linux; Android 16; SM-S931U1; wv) Mobile', true).faire('_isTele')).toBe(false);
    expect(appareil('Mozilla/5.0 (Windows NT 10.0; Win64; x64)', false).faire('_isTele')).toBe(false);
  });
});

describe('menus gardés dans l’écran', () => {
  // Écran de 960 × 540, comme la TV ; renvoie le style donné à un menu placé là
  const place = (left, top, right, bottom) => {
    const s = siteSur({ innerHeight: 540 });
    s.page.document = { documentElement: { clientWidth: 960 } };
    const menu = { style: {}, getBoundingClientRect: () => ({ left, top, right, bottom }) };
    s.page.garderDansEcran(menu);
    return menu.style;
  };
  it('ne déplace pas un menu déjà visible', () => expect(place(100, 110, 260, 300).transform).toBe(''));
  it('ramène un menu sorti à gauche (« Plus » sur TV) ou à droite', () => {
    expect(place(-61, 125, 99, 331).transform).toBe('translate(65px,0px)');
    expect(place(850, 125, 1010, 331).transform).toBe('translate(-54px,0px)');
  });
  it('fait défiler un menu trop haut', () => expect(place(100, 125, 260, 567).maxHeight).toBe('411px'));
});

describe('carte : nombre de générations', () => {
  // Arbre de trois générations numérotées 2, 3 et 5 (un numéro peut manquer), plus une quatrième sans lieu connu
  const carte = nb => {
    const s = site('carte.js');
    s.page.document = { getElementById: id => id === 'carte-gens' ? { value: nb } : null };
    s.faire(`_carteGens = [2, 3, 5, 6];
      _carteToutes = [[1, 2, 1900], [2, 2, 1905], [3, 3, 1930], [4, 5, 1960]].map(([id, generation, naissAnnee]) => ({ id, generation, naissAnnee }));
      _filtrerGenerations();`);
    return s.faire('({ ids: _cartePersons.map(p => p.id).join(), debut: _carteYearMin })');
  };
  it('compte à partir de la génération la plus ancienne', () => {
    expect(carte('1').ids).toBe('1,2');
    expect(carte('2').ids).toBe('1,2,3');
    expect(carte('3').ids).toBe('1,2,3,4');
  });
  it('laisse au dernier lieu connu une personne partie vers un lieu sans position', () => {
    const s = site('carte.js');
    s.faire(`_carteLieux = { Braga: { lat: 41.5, lng: -8.4 }, Lyon: { lat: 45.7, lng: 4.8 } };
      moi = { naissAnnee: 1900, lieuNaiss: 'Braga', deplacements: [{ annee: 1931, lieu: 'Inconnu' }, { annee: 1950, lieu: 'Lyon' }] };`);
    const lieu = annee => s.faire(`_locForPersonAtYear(moi, ${annee})?.lieu`);
    expect([1899, 1930, 1931, 1949, 1950].map(lieu)).toEqual([undefined, 'Braga', 'Braga', 'Braga', 'Lyon']);
  });
  it('« Toutes » n’écarte personne', () => expect(carte('0')).toEqual({ ids: '1,2,3,4', debut: 1900 }));
});

describe('carte : photos au même endroit', () => {
  const placer = (cibles, zoom) => site('carte.js').faire(`JSON.stringify(_placerPhotos(${JSON.stringify(cibles)}, ${zoom}))`);
  const decalages = (cibles, zoom) => Object.fromEntries(Object.entries(JSON.parse(placer(cibles, zoom))).map(([id, p]) => [id, p.shift]));
  // Deux lieux de Lisbonne à 97 m l'un de l'autre
  const lisbonne = { 1: { lat: 38.7222524, lng: -9.1393366, arrival: 1965 }, 2: { lat: 38.7213884, lng: -9.1395078, arrival: 1976 } };
  it('décale les personnes du même lieu, dans l’ordre d’arrivée', () => {
    const ici = arrival => ({ lat: 41.5, lng: -8.4, arrival });
    expect(decalages({ 1: ici(1930), 2: ici(1900), 3: ici(1930) }, 5)).toEqual({ 1: 15, 2: 0, 3: 30 });
  });
  it('décale aussi deux lieux voisins, tant que le zoom les confond', () => {
    expect(decalages(lisbonne, 5)).toEqual({ 1: 0, 2: 15 });
    expect(decalages(lisbonne, 10)).toEqual({ 1: 0, 2: 15 });
    expect(decalages(lisbonne, 17)).toEqual({ 1: 0, 2: 0 });
  });
  it('met chaque photo au-dessus de sa voisine de gauche', () => {
    const p = JSON.parse(placer({ ...lisbonne, 3: { ...lisbonne[1], arrival: 1950 } }, 5));
    expect([p[3], p[1], p[2]]).toEqual([{ shift: 0, rang: 1 }, { shift: 15, rang: 2 }, { shift: 30, rang: 3 }]);
  });
  it('ne laisse aucune photo sur une autre, même avec beaucoup de lieux voisins', () => {
    const cibles = {};
    for (let i = 1; i <= 60; i++) cibles[i] = { lat: 40 + (i % 7) * 0.003, lng: -8 + (i % 5) * 0.002, arrival: 1900 + i % 9 };
    for (const zoom of [3, 5, 8]) {
      const x = Object.entries(JSON.parse(placer(cibles, zoom))).map(([id, p]) => (cibles[id].lng + 180) / 360 * 256 * 2 ** zoom + p.shift).sort((a, b) => a - b);
      x.slice(1).forEach((v, i) => expect(v - x[i], `zoom ${zoom}`).toBeGreaterThan(11));
    }
  });
});
