// Fichier généré par « npm run legacy » à partir de js/init.js : ne pas modifier
function logAccess(type, elementId = null, elementName = null) {
	api("POST", "api/access_log.php", {
		type,
		element_id: elementId,
		element_name: elementName
	}).catch(() => {});
}
// ══════════════════════════════════════════════════════════════
//  ARBRES — filtre global
// ══════════════════════════════════════════════════════════════
const _isTouch = window.matchMedia("(pointer:coarse)").matches;
// TV : Android sans pointeur tactile (la Shield annonce une souris, d'autres TV n'annoncent rien).
// Ne pas se fier à maxTouchPoints : certaines TV déclarent un écran tactile qu'elles n'ont pas.
const _isTele = /Android/.test(navigator.userAgent) && !window.matchMedia("(any-pointer:coarse)").matches;
if (_isTele) document.documentElement.classList.add("tele");
// voir « TV » dans css/style.css
let _arbres = [], _currentArbreId = null, _currentMembers = null;
let _allLiens = [];
let _subtreeRootId = null;
// null = pas de filtre sous-arbre (non persisté)
function inCurrentTree(personId) {
	return !_currentMembers || _currentMembers.has(Number(personId));
}
// Options d'une liste de personnes à choix multiple. Les personnes déjà choisies mais absentes
// des candidats (autre arbre, hors arbre) y figurent aussi : l'enregistrement remplace toute la liste.
function personOptions(candidats, choisis) {
	const deja = new Set((choisis || []).map((p) => Number(p.id)));
	const vus = new Set(candidats.map((p) => Number(p.id)));
	const option = (p, texte) => `<option value="${p.id}"${deja.has(Number(p.id)) ? " selected" : ""}>${encodeHTML(texte)}</option>`;
	return candidats.map((p) => option(p, p.prenom)).join("") + (choisis || []).filter((p) => !vus.has(Number(p.id))).map((p) => option(p, `${p.prenom} ${fmtNom(p.nom)}`)).join("");
}
// Membres directs de l'arbre (ou du sous-arbre) affiché, sans les conjoints ; null = tout le monde
let _directMembersSet = null;
function inCurrentTreeDirect(personId) {
	return !_directMembersSet || _directMembersSet.has(Number(personId));
}
let _allTreeMembers = null;
// cache: Set of all IDs that belong to at least one tree
let _allTreeSpouses = null;
// cache: Set of spouse IDs of tree members
function _inAnyTree(personId) {
	if (!_arbres.length) return false;
	if (!_allTreeMembers) {
		_allTreeMembers = new Set(_arbres.flatMap((a) => a.membres.map(Number)));
		_allTreeSpouses = new Set();
		for (const l of _allLiens) {
			if (l.type === "conjoint" || l.type === "fiancailles") {
				const a = Number(l.personne_a), b = Number(l.personne_b);
				if (_allTreeMembers.has(a)) _allTreeSpouses.add(b);
				if (_allTreeMembers.has(b)) _allTreeSpouses.add(a);
			}
		}
	}
	return _allTreeMembers.has(Number(personId)) || _allTreeSpouses.has(Number(personId));
}
function _isDirectInAnyTree(personId) {
	_inAnyTree(personId);
	// ensure cache populated
	return !!(_allTreeMembers === null || _allTreeMembers === void 0 ? void 0 : _allTreeMembers.has(Number(personId)));
}
async function loadArbres() {
	try {
		const resp = await api("GET", "api/arbres.php");
		_arbres = resp.arbres || [];
		const migrations = resp.migrations || {};
		if (_currentArbreId && migrations[_currentArbreId]) _currentArbreId = migrations[_currentArbreId];
		const _lsSaved = localStorage.getItem("genealogie_arbre");
		if (_lsSaved && migrations[_lsSaved]) localStorage.setItem("genealogie_arbre", migrations[_lsSaved]);
	} catch {
		_arbres = [];
	}
	_allTreeMembers = null;
	_allTreeSpouses = null;
	// Charger les liens pour pouvoir inclure les conjoints dans le filtre
	try {
		_allLiens = await api("GET", "api/liens.php");
	} catch {}
	_arbres.sort((a, b) => {
		const na = a.prenom_b ? `${a.prenom_a} ${a.prenom_b}` : a.prenom_a;
		const nb = b.prenom_b ? `${b.prenom_a} ${b.prenom_b}` : b.prenom_a;
		return na.localeCompare(nb, undefined, { sensitivity: "base" });
	});
	if (!_currentArbreId || !_arbres.find((a) => a.id === _currentArbreId)) {
		var _arbres$;
		const _saved = localStorage.getItem("genealogie_arbre");
		_currentArbreId = _saved && _arbres.find((a) => a.id === _saved) ? _saved : ((_arbres$ = _arbres[0]) === null || _arbres$ === void 0 ? void 0 : _arbres$.id) || null;
	}
	_applyArbre();
	_renderArbreCombo();
}
// Personnes affichées pour des membres directs : eux, leurs conjoints ou fiancés, et les enfants de ceux-ci
function _avecConjoints(directs) {
	const conjoints = new Set(), tous = new Set(directs);
	for (const l of _allLiens) {
		if (l.type !== "conjoint" && l.type !== "fiancailles") continue;
		const a = Number(l.personne_a), b = Number(l.personne_b);
		if (directs.has(a)) conjoints.add(b);
		if (directs.has(b)) conjoints.add(a);
	}
	conjoints.forEach((id) => tous.add(id));
	for (const l of _allLiens) {
		if (l.type === "parent_enfant" && conjoints.has(Number(l.personne_a))) tous.add(Number(l.personne_b));
	}
	return tous;
}
// Recalcule le filtre à partir de l'arbre et du sous-arbre choisis
function _applyArbre() {
	const arbre = _arbres.find((a) => a.id === _currentArbreId);
	_directMembersSet = _subtreeRootId ? _computeDescendants(_subtreeRootId) : arbre ? new Set(arbre.membres.map(Number)) : null;
	_currentMembers = _directMembersSet && _avecConjoints(_directMembersSet);
}
function _renderArbreCombo() {
	var _currentArbreId2;
	const sel = document.getElementById("arbre-select");
	if (!sel) return;
	sel.innerHTML = _arbres.map((a) => {
		const nom = a.prenom_b ? `${a.prenom_a} ${T("lbl_et")} ${a.prenom_b}` : a.prenom_a;
		return `<option value="${encodeHTML(a.id)}">${encodeHTML(nom)}</option>`;
	}).join("");
	sel.value = (_currentArbreId2 = _currentArbreId) !== null && _currentArbreId2 !== void 0 ? _currentArbreId2 : "";
}
// Tout texte venant de la base passe par ici avant d'être inséré dans du HTML (contenu ou attribut).
function encodeHTML(s) {
	return String(s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/'/g, "&#39;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}
// Même chose pour un texte sur plusieurs lignes : les retours à la ligne deviennent des <br>
function encodeLignes(s) {
	return encodeHTML(s || "").replace(/\n/g, "<br>");
}
// ── Sous-arbre temporaire ────────────────────────────────────────────────────
function _computeDescendants(rootId) {
	const direct = new Set([Number(rootId)]);
	const queue = [Number(rootId)];
	// Inclure le/les conjoint(s) du root comme co-racines du BFS
	for (const l of _allLiens) {
		if (l.type === "conjoint" || l.type === "fiancailles") {
			const a = Number(l.personne_a), b = Number(l.personne_b);
			if (a === Number(rootId) && !direct.has(b)) {
				direct.add(b);
				queue.push(b);
			}
			if (b === Number(rootId) && !direct.has(a)) {
				direct.add(a);
				queue.push(a);
			}
		}
	}
	while (queue.length) {
		const pid = queue.shift();
		for (const l of _allLiens) {
			if (l.type === "parent_enfant" && Number(l.personne_a) === pid) {
				const child = Number(l.personne_b);
				if (!direct.has(child)) {
					direct.add(child);
					queue.push(child);
				}
			}
		}
	}
	return direct;
}
function setSubtree(personId) {
	var _document$querySelect;
	_subtreeRootId = Number(personId);
	const p = people.find((x) => x.id === _subtreeRootId);
	_applyArbre();
	const banner = document.getElementById("subtree-banner");
	if (banner) {
		document.getElementById("subtree-banner-label").textContent = `🌳 ${T("btn_subtree").replace("🌳 ", "")} : ${p ? fullName(p) : ""}`;
		document.querySelector("#subtree-banner button").textContent = T("btn_clear_subtree");
		banner.style.display = "flex";
	}
	renderTree();
	const activeView = (_document$querySelect = document.querySelector(".view.active")) === null || _document$querySelect === void 0 || (_document$querySelect = _document$querySelect.id) === null || _document$querySelect === void 0 ? void 0 : _document$querySelect.replace("view-", "");
	if (activeView && activeView !== "tree") showView(activeView, null);
}
function clearSubtree() {
	var _document$querySelect2;
	_subtreeRootId = null;
	_applyArbre();
	const banner = document.getElementById("subtree-banner");
	if (banner) banner.style.display = "none";
	renderTree();
	const activeView = (_document$querySelect2 = document.querySelector(".view.active")) === null || _document$querySelect2 === void 0 || (_document$querySelect2 = _document$querySelect2.id) === null || _document$querySelect2 === void 0 ? void 0 : _document$querySelect2.replace("view-", "");
	if (activeView && activeView !== "tree") showView(activeView, null);
}
function setCurrentArbre(id) {
	var _document$querySelect3;
	if (!_arbres.find((a) => a.id === id)) return;
	// arbre non accessible à cet utilisateur
	_subtreeRootId = null;
	const banner = document.getElementById("subtree-banner");
	if (banner) banner.style.display = "none";
	_currentArbreId = id;
	localStorage.setItem("genealogie_arbre", id);
	_applyArbre();
	updateAuthorPicker();
	renderTree();
	const activeView = (_document$querySelect3 = document.querySelector(".view.active")) === null || _document$querySelect3 === void 0 || (_document$querySelect3 = _document$querySelect3.id) === null || _document$querySelect3 === void 0 ? void 0 : _document$querySelect3.replace("view-", "");
	if (activeView && activeView !== "tree") showView(activeView, null);
}
// ══════════════════════════════════════════════════════════════
//  INIT
// ══════════════════════════════════════════════════════════════
async function init() {
	try {
		const r = await api("GET", "api/auth.php?action=me");
		currentUser = r.user;
		document.getElementById("user-badge").textContent = r.user.nom + " (" + T("role_" + r.user.role) + ")";
		if (r.user.role === "admin") document.getElementById("nav-admin-wrap").style.display = "";
		if (r.user.role === "admin" || r.user.role === "editeur") document.getElementById("nav-quality").style.display = "";
		// Masquer bouton ajouter pour lecteurs
		if (r.user.role === "lecteur") {
			document.getElementById("btn-add-person").style.display = "none";
			document.getElementById("btn-add-person-tree").style.display = "none";
			document.getElementById("btn-add-event").style.display = "none";
			document.getElementById("btn-add-anecdote").style.display = "none";
			document.getElementById("btn-add-tresor").style.display = "none";
			document.getElementById("btn-add-recette").style.display = "none";
			document.getElementById("btn-add-auto").style.display = "none";
		}
	} catch {
		window.location.href = "login.html";
		return;
	}
	// nav — attaché avant tout appel potentiellement plantant
	document.getElementById("nav").addEventListener("click", (e) => {
		for (const nom of ["admin", "plus"]) {
			if (!e.target.closest("#nav-" + nom)) continue;
			const menu = document.getElementById(nom + "-dropdown");
			if (menu.classList.toggle("open")) garderDansEcran(menu);
			return;
		}
		const btn = e.target.closest("button[data-view]");
		if (!btn) return;
		showView(btn.dataset.view);
	});
	// Fermer les dropdowns en cliquant ailleurs
	document.addEventListener("click", (e) => {
		var _document$getElementB, _document$getElementB2;
		if (!e.target.closest("#nav-admin-wrap")) (_document$getElementB = document.getElementById("admin-dropdown")) === null || _document$getElementB === void 0 ? void 0 : _document$getElementB.classList.remove("open");
		if (!e.target.closest("#nav-plus-wrap")) (_document$getElementB2 = document.getElementById("plus-dropdown")) === null || _document$getElementB2 === void 0 ? void 0 : _document$getElementB2.classList.remove("open");
	});
	document.getElementById("btn-add-person").onclick = () => showPersonForm(null);
	document.getElementById("btn-add-event").onclick = () => showEventForm(null);
	document.getElementById("btn-add-anecdote").onclick = () => showAnecdoteForm(null);
	document.getElementById("btn-add-tresor").onclick = () => showTresorForm(null);
	document.getElementById("btn-add-recette").onclick = () => showRecetteForm(null);
	document.getElementById("btn-add-auto").onclick = () => showAutoForm(null);
	await loadPeople();
	await loadArbres();
	// Restaurer la langue sauvegardée (après loadArbres pour que _renderArbreCombo ait les données)
	currentLang = localStorage.getItem("lang") || "fr";
	const _m = LANG_META[currentLang] || LANG_META["fr"];
	const _f = document.getElementById("lang-flag");
	const _c = document.getElementById("lang-code");
	if (_f) _f.innerHTML = _m.flag;
	if (_c) _c.textContent = _m.code;
	applyLang();
	updateAuthorPicker();
	initAutoTranslate();
	renderTree();
	// Deep linking via URL hash
	await _handleHash(window.location.hash.slice(1));
	// Sans hash (ou hash vers une fiche) : noter la vue affichée pour que l'URL soit toujours partageable
	if (!_lastViewHash) {
		var _document$querySelect4;
		const _active = (_document$querySelect4 = document.querySelector(".view.active")) === null || _document$querySelect4 === void 0 || (_document$querySelect4 = _document$querySelect4.id) === null || _document$querySelect4 === void 0 ? void 0 : _document$querySelect4.replace(/^view-/, "");
		if (_active) _lastViewHash = "#" + _active;
	}
	if (!window.location.hash) _restoreViewHash();
	window.addEventListener("hashchange", (e) => {
		const hash = new URL(e.newURL).hash.slice(1);
		_handleHash(hash);
	});
	// Rappel choix de prénom (tous les rôles, 1 fois par jour max)
	if (!authorName) {
		const _DAY = 24 * 60 * 60 * 1e3;
		const _stored = localStorage.getItem("genealogie_author_reminder");
		if (!_stored || Date.now() >= parseInt(_stored)) {
			localStorage.setItem("genealogie_author_reminder", Date.now() + _DAY);
			setTimeout(() => toast(T("author_reminder"), "info", 6e3), 2e3);
		}
	}
}
const _adminViews = [
	"admin-comptes",
	"admin-export",
	"admin-import",
	"admin-notif",
	"admin-password",
	"admin-orphans",
	"admin-logs",
	"admin-dev",
	"admin-access",
	"admin-lieux"
];
const _editorViews = ["quality"];
const _validViews = [
	"tree",
	"list",
	"events",
	"anecdotes",
	"tresors",
	"recettes",
	"autos",
	"timeline",
	"news",
	"carte",
	..._adminViews,
	..._editorViews
];
async function _handleHash(hash) {
	if (!hash) return;
	// Vieux Safari : pas de menu Carte (voir index.php), un lien #carte reste sur la vue en cours
	if (hash === "carte" && !document.querySelector("nav button[data-view=\"carte\"]")) return;
	const membersMatch = hash.match(/^list\?(.*)$/);
	if (membersMatch) {
		var _document$getElementB3, _document$getElementB4, _document$getElementB5, _document$getElementB6;
		const params = new URLSearchParams(membersMatch[1]);
		const arbre = params.get("arbre");
		if (arbre && _arbres.find((a) => a.id === arbre)) {
			_currentArbreId = arbre;
			localStorage.setItem("genealogie_arbre", arbre);
			_applyArbre();
			updateAuthorPicker();
			_renderArbreCombo();
		}
		const sort = params.get("sort");
		if (sort && [
			"date",
			"alpha",
			"birthday"
		].includes(sort)) currentSort = sort;
		const filter = params.get("filter");
		if (filter && [
			"all",
			"male",
			"female",
			"living",
			"deceased"
		].includes(filter)) currentFilter = filter;
		const q = params.get("q") || "";
		const searchEl = document.getElementById("search");
		if (searchEl) searchEl.value = q;
		showView("list");
		(_document$getElementB3 = document.getElementById("sort-btn-date")) === null || _document$getElementB3 === void 0 ? void 0 : _document$getElementB3.classList.toggle("active", currentSort === "date");
		(_document$getElementB4 = document.getElementById("sort-btn-alpha")) === null || _document$getElementB4 === void 0 ? void 0 : _document$getElementB4.classList.toggle("active", currentSort === "alpha");
		(_document$getElementB5 = document.getElementById("sort-btn-birthday")) === null || _document$getElementB5 === void 0 ? void 0 : _document$getElementB5.classList.toggle("active", currentSort === "birthday");
		document.querySelectorAll(".filter-btn").forEach((b) => {
			var _b$getAttribute;
			return b.classList.toggle("active", ((_b$getAttribute = b.getAttribute("data-filter")) !== null && _b$getAttribute !== void 0 ? _b$getAttribute : "all") === currentFilter);
		});
		(_document$getElementB6 = document.getElementById("sort-btn-" + currentSort)) === null || _document$getElementB6 === void 0 ? void 0 : _document$getElementB6.classList.add("active");
		return;
	}
	if (_validViews.includes(hash)) {
		if (!_adminViews.includes(hash) && !_editorViews.includes(hash) || currentUser.role === "admin" || _editorViews.includes(hash) && currentUser.role === "editeur") {
			showView(hash);
		}
		return;
	}
	const entityMatch = hash.match(/^(person|event|anecdote|tresor|recette|auto)\/(\d+)$/);
	if (entityMatch) {
		const [, type, idStr] = entityMatch;
		const openFns = {
			person: openPerson,
			event: openEvent,
			anecdote: openAnecdote,
			tresor: openTresor,
			recette: openRecette,
			auto: openAuto
		};
		try {
			await openFns[type](parseInt(idStr));
		} catch (e) {
			console.warn("Entity deep link failed:", e);
		}
		return;
	}
	const photoMatch = hash.match(/^photo\/([^/]+)\/(\d+)$/);
	if (photoMatch) {
		const [, photoSrc, photoIdStr] = photoMatch;
		try {
			const data = await api("GET", `api/tagged_photo.php?source=${encodeURIComponent(photoSrc)}&photo_id=${photoIdStr}`);
			if (data.photos && data.photos.length) {
				_lbGallery = data.photos.map((p) => imgUrl(p.chemin));
				_lbGalleryMeta = data.photos.map((p) => ({
					photoId: p.id,
					source: photoSrc,
					parentId: data.parent_id,
					parentName: data.parent_name
				}));
				const idx = data.photos.findIndex((p) => p.id === parseInt(photoIdStr));
				openLightbox(idx >= 0 ? idx : 0);
			}
		} catch (e) {
			console.warn("Photo deep link failed:", e);
		}
	}
}
// ══════════════════════════════════════════════════════════════
//  Global error handler — évite l'écran blanc sur erreur JS inattendue
// ══════════════════════════════════════════════════════════════
window.addEventListener("unhandledrejection", (e) => {
	var _e$reason;
	const msg = ((_e$reason = e.reason) === null || _e$reason === void 0 ? void 0 : _e$reason.message) || "Erreur inattendue";
	const b = document.getElementById("_err-banner") || (() => {
		const el = document.createElement("div");
		el.id = "_err-banner";
		Object.assign(el.style, {
			position: "fixed",
			top: "0",
			left: "0",
			right: "0",
			padding: "12px 16px",
			background: "#5a4e3a",
			color: "#fff",
			fontSize: "14px",
			zIndex: "9999",
			textAlign: "center",
			display: "flex",
			alignItems: "center",
			justifyContent: "center",
			gap: "12px"
		});
		document.body.appendChild(el);
		return el;
	})();
	const label = (typeof T === "function" ? T("err_unexpected") : null) || "Une erreur est survenue. Appuyez sur le bouton pour recharger la page.";
	const btnLabel = (typeof T === "function" ? T("btn_reload") : null) || "Rafraîchir";
	b.innerHTML = `<span>${label}</span><button onclick="location.reload()" style="background:#fff;color:#5a4e3a;border:none;border-radius:4px;padding:4px 12px;font-size:13px;font-weight:600;cursor:pointer;">${btnLabel}</button>`;
	e.preventDefault();
});
// ══════════════════════════════════════════════════════════════
//  API helper
// ══════════════════════════════════════════════════════════════
async function api(method, url, body) {
	const opts = {
		method,
		headers: {}
	};
	if (authorName) opts.headers["X-Author-Name"] = btoa(unescape(encodeURIComponent(authorName)));
	if (_currentArbreId) opts.headers["X-Arbre-Id"] = _currentArbreId;
	if (body instanceof FormData) {
		opts.body = body;
	} else if (body) {
		opts.headers["Content-Type"] = "application/json";
		opts.body = JSON.stringify(body);
	}
	const r = await fetch(url, opts);
	// Session finie : on quitte la page, l'appelant ne doit pas continuer sans réponse
	if (r.status === 401) {
		window.location.href = "login.html";
		return new Promise(() => {});
	}
	let d;
	try {
		d = await r.json();
	} catch {
		throw new Error(T(r.status === 413 ? "err_photo_trop_grosse" : "err_serveur"));
	}
	if (!r.ok) throw new Error(d.error || T("err_serveur"));
	return d;
}
// ══════════════════════════════════════════════════════════════
//  PHOTOS À ENVOYER — partagé par tous les formulaires
// ══════════════════════════════════════════════════════════════
let _photosChoisies = [];
// photos du formulaire ouvert, pas encore envoyées
// Zone de choix des photos. À appeler en construisant le formulaire : elle repart de zéro, pour
// qu'une photo choisie puis abandonnée ne parte pas sur la fiche suivante.
function zonePhotos() {
	_photosChoisies = [];
	return `<div class="upload-zone">
      <input type="file" accept="image/*" multiple onchange="choisirPhotos(this)">
      <div class="upload-icon">📷</div>
      <div class="upload-label">${T(_isTouch ? "lbl_upload_hint_touch" : "lbl_upload_hint")}<br><span style="font-size:.7rem;color:var(--ink3);">${T("lbl_upload_max")}</span></div>
    </div>
    <div class="upload-preview"></div>`;
}
function choisirPhotos(input) {
	_photosChoisies = Array.from(input.files);
	const apercu = input.closest(".upload-zone").nextElementSibling;
	apercu.innerHTML = "";
	_photosChoisies.forEach((f) => {
		const img = document.createElement("img");
		img.alt = "";
		apercu.appendChild(img);
		const r = new FileReader();
		r.onload = (e) => {
			img.src = e.target.result;
		};
		r.readAsDataURL(f);
	});
}
// Envoie les photos choisies une par une. En cas d'échec l'erreur remonte à l'appelant, et un
// nouvel essai n'envoie que celles qui restent.
async function envoyerPhotos(url, champs = {}) {
	while (_photosChoisies.length) {
		const fd = new FormData();
		fd.append("photo", _photosChoisies[0]);
		Object.entries(champs).forEach(([nom, valeur]) => fd.append(nom, valeur));
		await api("POST", url, fd);
		_photosChoisies.shift();
	}
}
// Bouton « Ajouter les photos » d'un formulaire : enregistre aussi les textes, pour ne pas les perdre
function ajouterPhotos(enregistrer, id) {
	if (!_photosChoisies.length) {
		toast(T("error_no_photo"), "error");
		return;
	}
	enregistrer(id);
}
// Menu qui vient de s'ouvrir : le ramène dans l'écran s'il en dépasse, et le fait défiler s'il est trop haut.
// La marge reste sous les 9 px du pointeur de BLBrowser, pour qu'en bas de l'écran il soit encore sur le menu.
function garderDansEcran(menu) {
	const marge = 4;
	Object.assign(menu.style, {
		transform: "",
		maxHeight: "",
		overflowY: "auto"
	});
	const b = menu.getBoundingClientRect();
	const dx = Math.max(marge - b.left, Math.min(0, document.documentElement.clientWidth - marge - b.right));
	const dy = Math.max(0, marge - b.top);
	if (dx || dy) menu.style.transform = `translate(${dx}px,${dy}px)`;
	menu.style.maxHeight = Math.max(80, window.innerHeight - marge - b.top - dy) + "px";
}
// Fiche ouverte dans la fenêtre partagée par toutes les rubriques
function afficherFiche(html, hash, largeur = "") {
	const fenetre = document.getElementById("modal-person-view");
	const fond = document.getElementById("modal-person-view-overlay");
	fenetre.innerHTML = html;
	fenetre.style.maxWidth = largeur;
	fond.classList.add("open");
	fenetre.scrollTop = fond.scrollTop = 0;
	// sur TV, c'est le fond qui défile
	history.replaceState(null, "", "#" + hash);
}
// ══════════════════════════════════════════════════════════════
//  VIEWS
// ══════════════════════════════════════════════════════════════
// Dernier hash de vue (onglet), remis dans l'URL quand on ferme une fiche ou une photo
let _lastViewHash = "";
function _restoreViewHash() {
	history.replaceState(null, "", window.location.pathname + window.location.search + _lastViewHash);
}
function showView(name) {
	var _document$getElementB7, _document$getElementB8, _document$getElementB9, _document$getElementB10;
	if (name !== "carte") _arreterCarte();
	document.querySelectorAll(".view").forEach((v) => v.classList.remove("active"));
	document.querySelectorAll("nav button").forEach((b) => b.classList.remove("active"));
	document.getElementById("view-" + name).classList.add("active");
	(_document$getElementB7 = document.getElementById("admin-dropdown")) === null || _document$getElementB7 === void 0 ? void 0 : _document$getElementB7.classList.remove("open");
	(_document$getElementB8 = document.getElementById("plus-dropdown")) === null || _document$getElementB8 === void 0 ? void 0 : _document$getElementB8.classList.remove("open");
	_lastViewHash = "#" + name;
	history.replaceState(null, "", _lastViewHash);
	logAccess("vue", null, name);
	// Marquer le bouton nav actif
	const navBtn = document.querySelector(`nav button[data-view="${name}"]`);
	if (navBtn) navBtn.classList.add("active");
	if (name.startsWith("admin-") || name === "quality") (_document$getElementB9 = document.getElementById("nav-admin")) === null || _document$getElementB9 === void 0 ? void 0 : _document$getElementB9.classList.add("active");
	const _plusViews = [
		"anecdotes",
		"tresors",
		"recettes",
		"autos",
		"timeline"
	];
	if (_plusViews.includes(name)) (_document$getElementB10 = document.getElementById("nav-plus")) === null || _document$getElementB10 === void 0 ? void 0 : _document$getElementB10.classList.add("active");
	// Charger les données
	if (name === "tree") {
		centerTree();
	}
	if (name === "list") {
		renderList();
	}
	if (name === "events") {
		loadEvents();
	}
	if (name === "anecdotes") {
		loadAnecdotes();
	}
	if (name === "tresors") {
		loadTresors();
	}
	if (name === "recettes") {
		loadRecettes();
	}
	if (name === "autos") {
		loadAutos();
	}
	if (name === "timeline") {
		loadTimeline();
	}
	if (name === "carte") {
		loadCarte();
	}
	if (name === "admin-comptes") {
		loadUsers();
	}
	if (name === "admin-notif") {
		loadNotifEmails();
	}
	if (name === "admin-logs") {
		loadModificationLog();
	}
	if (name === "quality") {
		loadQualityCheck();
	}
	if (name === "admin-lieux") {
		loadLieux();
	}
	if (name === "admin-access") {
		loadAccessLog();
	}
	if (name === "news") {
		loadNews(0);
	}
}
// ══════════════════════════════════════════════════════════════
//  PEOPLE — load & tree
// ══════════════════════════════════════════════════════════════
async function loadPeople() {
	people = await api("GET", "api/personnes.php");
	people.sort((a, b) => {
		const f = a.prenom.localeCompare(b.prenom, undefined, { sensitivity: "base" });
		return f !== 0 ? f : a.nom.localeCompare(b.nom, undefined, { sensitivity: "base" });
	});
}
// Nom de famille affiché toujours pareil : initiale en majuscule pour chaque nom
// (« lopes da SILVA-ferreira » → « Lopes da Silva-Ferreira »), particules en minuscules.
const NOM_PARTICULES = new Set([
	"de",
	"da",
	"do",
	"das",
	"dos",
	"e",
	"d",
	"di",
	"du",
	"des",
	"del",
	"della",
	"van",
	"von",
	"der",
	"den",
	"y"
]);
function fmtNom(s) {
	if (!s) return s || "";
	return String(s).trim().replace(/\s+/g, " ").toLowerCase().split(" ").map((w) => {
		if (NOM_PARTICULES.has(w)) return w;
		const m = w.match(/^(d['’])(.+)$/);
		const cap = (x) => x.replace(/(^|[-'’])(\p{L})/gu, (_, a, b) => a + b.toUpperCase());
		return m ? m[1] + cap(m[2]) : cap(w);
	}).join(" ");
}
function initials(p) {
	return ((p.prenom || "")[0] || "") + (fmtNom(p.nom)[0] || "").toUpperCase();
}
function fullName(p) {
	return p.prenom + " " + fmtNom(p.nom);
}
function fmtDate(d) {
	if (!d) return null;
	const p = d.split("-");
	return p.length === 3 ? p[2] + "/" + p[1] + "/" + p[0] : d;
}
// ── Champ de date ─────────────────────────────────────────────
// Saisie en JJ/MM/AAAA dans toutes les langues, comme à l'affichage. Un <input type="date"> suit la langue
// du navigateur et non celle du site : en anglais américain, il demandait 12/26/1936. Il ne sert plus qu'au
// calendrier, ouvert par le bouton (absent des navigateurs qui ne savent pas l'ouvrir).
function champDate(id, iso) {
	const texte = fmtDate(iso) || "";
	const calendrier = "showPicker" in document.createElement("input") ? `<button type="button" onclick="choisirDate(this)" title="${T("lbl_calendrier")}" aria-label="${T("lbl_calendrier")}">📅</button><input type="date" tabindex="-1" aria-hidden="true">` : "";
	return `<div class="champ-date"><input id="${id}" inputmode="numeric" autocomplete="off" dir="ltr" maxlength="10" placeholder="${T("ph_date")}" value="${encodeHTML(dateISO(texte) ? texte : "")}" oninput="saisieDate(this)" onchange="verifDate(this)">${calendrier}</div>`;
}
// Texte saisi → AAAA-MM-JJ ; '' si vide, null si ce n'est pas une date (26/12/1936, 26.12.1936, 26121936…)
function dateISO(texte) {
	const t = String(texte).trim().replace(/[۰-۹٠-٩]/g, (c) => c.charCodeAt(0) & 15);
	// chiffres persans et arabes
	if (!t) return "";
	const m = t.match(/^(\d{1,2})[/. -](\d{1,2})[/. -](\d{4})$/) || t.match(/^(\d{2})(\d{2})(\d{4})$/);
	if (!m) return null;
	const d = new Date(Date.UTC(m[3], m[2] - 1, m[1]));
	if (d.getUTCFullYear() !== +m[3] || d.getUTCMonth() !== m[2] - 1 || d.getUTCDate() !== +m[1]) return null;
	return `${m[3]}-${m[2].padStart(2, "0")}-${m[1].padStart(2, "0")}`;
}
// Ajoute les barres pendant la frappe, sauf quand on efface ou qu'on corrige au milieu
function saisieDate(el) {
	var _el$dataset$avant;
	const avant = (_el$dataset$avant = el.dataset.avant) !== null && _el$dataset$avant !== void 0 ? _el$dataset$avant : el.defaultValue;
	let v = el.value;
	if (v.length > avant.length && el.selectionStart === v.length) {
		v = v.replace(/\/[/. -]$/, "/");
		// barre tapée juste après celle ajoutée
		if (/^(\d{2}|\d{1,2}\/\d{2})$/.test(v)) v += "/";
		if (v !== el.value) el.value = v;
	}
	el.dataset.avant = v;
	el.classList.remove("invalide");
}
function verifDate(el) {
	const iso = dateISO(el.value);
	el.classList.toggle("invalide", iso === null);
	if (iso === null) toast(T("err_date"), "error", 5e3);
	else el.dataset.avant = el.value = fmtDate(iso) || "";
	return iso !== null;
}
// Avant d'enregistrer : faux, avec un message, si une des dates est mal écrite (sinon elle serait effacée)
function datesOk(...ids) {
	const faux = ids.map((id) => document.getElementById(id)).find((el) => !verifDate(el));
	if (faux) faux.focus();
	return !faux;
}
function lireDate(id) {
	return dateISO(document.getElementById(id).value) || null;
}
function choisirDate(btn) {
	const champ = btn.previousElementSibling, cal = btn.nextElementSibling;
	cal.value = dateISO(champ.value) || "";
	cal.onchange = () => {
		champ.value = fmtDate(cal.value) || "";
		verifDate(champ);
	};
	cal.showPicker();
}
function genLabel(g) {
	return GEN_LABELS()[g] || T("form_generation") + " " + g;
}
function isDeceased(p) {
	return !!(p.deces || p.vivant === 0 || p.vivant === "0");
}
// Âge en années révolues : au décès, sinon aujourd'hui. Inconnu pour un défunt sans date de décès.
function calcAge(p) {
	if (!p.naissance || isDeceased(p) && !p.deces) return null;
	const auj = new Date();
	const [a1, m1, j1] = p.naissance.split("-").map(Number);
	const [a2, m2, j2] = p.deces ? p.deces.split("-").map(Number) : [
		auj.getFullYear(),
		auj.getMonth() + 1,
		auj.getDate()
	];
	return a2 - a1 - (m2 < m1 || m2 === m1 && j2 < j1 ? 1 : 0);
}
function avatarHTML(p, cls = "p-avatar") {
	if (p.chemin_thumb) return `<div class="${cls} ${p.genre}"><img src="${imgUrl(p.chemin_thumb)}" alt=""></div>`;
	return `<div class="${cls} ${p.genre}">${encodeHTML(initials(p))}</div>`;
}
// Hauteur réelle de l'en-tête (il passe sur plusieurs lignes sur téléphone) : sur PC, la vue arbre
// s'en sert pour remplir exactement l'écran. Sur téléphone, l'arbre fait tout l'écran : tant que la
// page n'est pas remontée (en-tête visible), l'arbre ne défile pas verticalement, pour qu'un seul
// glissement vers le haut fasse remonter toute la page ; le défilement latéral reste à l'arbre.
(function trackHeaderHeight() {
	const header = document.querySelector("header");
	if (!header) return;
	const apply = () => document.documentElement.style.setProperty("--header-h", header.offsetHeight + "px");
	apply();
	if (window.ResizeObserver) new ResizeObserver(apply).observe(header);
	else window.addEventListener("resize", apply);
	const wrap = document.querySelector("#view-tree .tree-wrap");
	if (!wrap) return;
	const lockTree = () => {
		const se = document.scrollingElement;
		wrap.classList.toggle("lock-y", se.scrollTop < se.scrollHeight - window.innerHeight - 1);
	};
	window.addEventListener("scroll", lockTree, { passive: true });
	window.addEventListener("resize", lockTree);
	// changement de vue ou d'arbre : la hauteur de la page change sans forcément faire défiler
	if (window.ResizeObserver) new ResizeObserver(lockTree).observe(document.body);
	lockTree();
})();
// TV : une fiche arrivée en bout de course laisserait le pointeur faire défiler la page derrière elle.
// La page reste où elle était tant qu'une fiche, un formulaire ou une photo est ouvert.
if (_isTele) {
	let hauteurPage = window.scrollY;
	window.addEventListener("scroll", () => {
		if (document.querySelector(".overlay.open,.lightbox.open")) window.scrollTo(0, hauteurPage);
		else hauteurPage = window.scrollY;
	}, { passive: true });
}
