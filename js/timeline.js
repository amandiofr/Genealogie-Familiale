// ══════════════════════════════════════════════════════════════
//  TIMELINE
// ══════════════════════════════════════════════════════════════
async function loadTimeline() {
  const evts = await api('GET', 'api/evenements.php');

  const entries = [];

  // Naissances et décès depuis les membres directs de l'arbre courant (sans conjoints)
  people.forEach(p => {
    if (!inCurrentTreeDirect(p.id)) return;
    entries.push({
      group: 'life',
      date: p.naissance || null,
      icon: '👶',
      title: fullName(p),
      sub: fmtDate(p.naissance) || null,
      onclick: `openPerson(${p.id})`
    });
    if (p.deces) entries.push({
      group: 'life',
      date: p.deces,
      icon: '🕊',
      title: fullName(p),
      sub: fmtDate(p.deces) || null,
      onclick: `openPerson(${p.id})`
    });
  });

  // Événements de l'arbre courant (membres directs uniquement, sans conjoints)
  const _directMembers = (() => {
    if (!_currentArbreId || !_arbres.length) return null;
    const arbre = _arbres.find(a => a.id === _currentArbreId);
    return arbre ? new Set(arbre.membres.map(Number)) : null;
  })();
  const isDirect = id => _directMembers ? _directMembers.has(Number(id)) : inCurrentTreeDirect(Number(id));
  const pairKey = (a, b) => [Number(a), Number(b)].sort((x, y) => x - y).join('-');
  const conjointLinks = (_allLiens || []).filter(l => l.type === 'conjoint');
  const linkByPair = new Map(conjointLinks.map(l => [pairKey(l.personne_a, l.personne_b), l]));

  // Mariages saisis comme événement ; sans date, on reprend celle du lien conjoint du couple
  const coveredPairs = new Set();
  const filteredEvts = evts.filter(e => e.type === 'mariage' && (!_directMembers || e.personne_ids.some(id => _directMembers.has(id))));
  filteredEvts.forEach(e => {
    const ids = e.personne_ids || [];
    let linkDate = null;
    for (let i = 0; i < ids.length; i++) for (let j = i + 1; j < ids.length; j++) {
      const k = pairKey(ids[i], ids[j]);
      coveredPairs.add(k);
      if (!linkDate && linkByPair.get(k)?.date_debut) linkDate = linkByPair.get(k).date_debut;
    }
    const date = e.date_debut || linkDate || null;
    entries.push({
      group: 'mariage',
      date,
      icon: EVT_ICONS[e.type] || '📌',
      title: e.titre,
      sub: fmtDate(date) || null,
      onclick: `openEvent(${e.id})`
    });
  });

  // Mariages saisis seulement comme lien conjoint (avec une date), sans événement correspondant
  const seenPairs = new Set();
  conjointLinks.forEach(l => {
    const k = pairKey(l.personne_a, l.personne_b);
    if (!l.date_debut || coveredPairs.has(k) || seenPairs.has(k)) return;
    if (!isDirect(l.personne_a) && !isDirect(l.personne_b)) return;
    seenPairs.add(k);
    const pa = people.find(p => p.id === Number(l.personne_a));
    const pb = people.find(p => p.id === Number(l.personne_b));
    if (!pa || !pb) return;
    const main = isDirect(pa.id) ? pa : pb;
    entries.push({
      group: 'mariage',
      date: l.date_debut,
      icon: EVT_ICONS.mariage || '💍',
      title: `${pa.prenom} & ${pb.prenom}`,
      sub: fmtDate(l.date_debut) || null,
      onclick: `openPerson(${main.id})`
    });
  });

  // Tri chronologique croissant, entrées sans date en dernier
  entries.sort((a, b) => {
    if (!a.date && !b.date) return 0;
    if (!a.date) return 1;
    if (!b.date) return -1;
    return a.date < b.date ? -1 : a.date > b.date ? 1 : 0;
  });

  const el = document.getElementById('timeline-list');
  if (!entries.length) {
    el.innerHTML = `<div class="empty"><div class="empty-icon">🕰</div><div class="empty-title">${T('empty_timeline')}</div><div class="empty-sub">${T('empty_timeline_sub')}</div></div>`;
    return;
  }

  let html = `
    <div class="tl-wrap">
      <div class="tl-rail tl-rail-life"></div>
      <div class="tl-rail tl-rail-mariage"></div>
      <div class="tl-item tl-item-life tl-item-lbl"><div class="tl-dot"></div><div class="tl-rail-label">${T('tl_label_life')}</div></div>
      <div class="tl-item tl-item-mariage tl-item-lbl"><div class="tl-dot"></div><div class="tl-rail-label">${T('tl_label_mariage')}</div></div>`;

  let lastDecade = null;
  let lastFive   = null;
  let shownBlank = false;

  entries.forEach(e => {
    if (!e.date) {
      if (!shownBlank) {
        shownBlank = true;
        html += `<div class="tl-year tl-year-decade"><span>—</span></div>`;
      }
    } else {
      const yr      = parseInt(e.date.substring(0, 4), 10);
      const decade  = Math.floor(yr / 10) * 10;
      const five    = Math.floor(yr / 5)  * 5;
      if (decade !== lastDecade) {
        lastDecade = decade;
        lastFive   = five;
        html += `<div class="tl-year tl-year-decade"><span>${decade}</span></div>`;
      } else if (five !== lastFive) {
        lastFive = five;
        html += `<div class="tl-year tl-year-five"><span>${five}</span></div>`;
      }
    }

    html += `
      <div class="tl-item tl-item-${e.group}">
        <div class="tl-dot"></div>
        <div class="tl-card" onclick="${e.onclick}">
          <div class="tl-card-head">
            <span class="tl-card-icon">${e.icon}</span>
            <span class="tl-card-title">${encodeHTML(e.title)}</span>
          </div>
          ${e.sub ? `<div class="tl-card-date">${e.sub}</div>` : ''}
        </div>
      </div>`;
  });
  html += '</div>';
  el.innerHTML = html;
}
