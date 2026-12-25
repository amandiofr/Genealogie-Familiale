// Fichier généré par « npm run legacy » à partir de js/translate.js : ne pas modifier
// ══════════════════════════════════════════════════════════════
//  TRADUCTION AUTOMATIQUE
// ══════════════════════════════════════════════════════════════
let autoTranslate = localStorage.getItem("autoTranslate") !== "0";
// Cache persisté dans localStorage
const _CACHE_KEY = "genealogie_translate_cache";
let _translateCache = {};
try {
	_translateCache = JSON.parse(localStorage.getItem(_CACHE_KEY) || "{}");
} catch {
	_translateCache = {};
}
function _saveTrCache() {
	try {
		localStorage.setItem(_CACHE_KEY, JSON.stringify(_translateCache));
	} catch {}
}
function setAutoTranslate(val) {
	var _document$querySelect;
	autoTranslate = val;
	localStorage.setItem("autoTranslate", val ? "1" : "0");
	// Vider le cache pour forcer une nouvelle traduction
	_translateCache = {};
	localStorage.removeItem(_CACHE_KEY);
	// Recharger la vue active
	const active = (_document$querySelect = document.querySelector(".view.active")) === null || _document$querySelect === void 0 || (_document$querySelect = _document$querySelect.id) === null || _document$querySelect === void 0 ? void 0 : _document$querySelect.replace("view-", "");
	if (active) showView(active);
}
// Traduit un texte vers currentLang, avec cache
// Les portions entre "..." sont protégées de la traduction (affichées telles quelles, avec les guillemets)
// Retourne une Promise<string>
async function translateText(text) {
	if (!autoTranslate || !text) return text;
	// Remplacer "texte protégé" par un span notranslate que Google Translate respecte
	// Google reçoit du HTML : les & < > du texte sont encodés (le serveur les décode au retour) et
	// les retours à la ligne passent en <br>, sinon les paragraphes reviennent collés
	const prepared = text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"([^"]+)"/g, (_, inner) => `<span class="notranslate">"${inner}"</span>`).replace(/\r?\n/g, "<br>");
	const key = prepared + "|" + currentLang;
	let translated;
	if (_translateCache[key]) {
		translated = _translateCache[key];
	} else {
		try {
			const d = await api("POST", "api/translate.php", {
				text: prepared,
				target: currentLang
			});
			// Supprimer les balises span ajoutées, conserver uniquement le contenu
			translated = d.translation.trim().replace(/<span[^>]*>/gi, "").replace(/<\/span>/gi, "").replace(/[ \n]*<br\s*\/?>[ \n]*/gi, "\n");
			_translateCache[key] = translated;
			_saveTrCache();
		} catch {
			translated = text;
		}
	}
	return translated;
}
// Traduit plusieurs champs d'un objet et retourne un nouvel objet avec les champs traduits
// fields: tableau de noms de champs à traduire
async function translateFields(obj, fields) {
	if (!autoTranslate) return obj;
	const result = { ...obj };
	await Promise.all(fields.map(async (f) => {
		if (obj[f]) result[f] = await translateText(obj[f]);
	}));
	return result;
}
// Initialiser la case à cocher au chargement
function initAutoTranslate() {
	const cb = document.getElementById("auto-translate-cb");
	if (cb) cb.checked = autoTranslate;
}
