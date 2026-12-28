// Fichier généré par « npm run legacy » à partir de js/carte.js : ne pas modifier
// ══════════════════════════════════════════════════════════════
//  CARTE — localisation des membres dans le temps
// ══════════════════════════════════════════════════════════════
let _carteMap = null;
let _carteLieuxNorm = {};
let _carteMarkers = {};
// personId → { marker, pin, lat, lng }
let _carteInfoWindow = null;
let _carteToutes = [];
// personnes localisables de l'arbre, toutes générations
let _cartePersons = [];
// celles des générations choisies
let _carteGens = [];
// générations de l'arbre, de la plus ancienne à la plus récente
let _carteLieux = {};
let _carteYear = null;
let _carteYearMin = 1800;
let _carteYearMax = new Date().getFullYear();
let _cartePlaying = false;
let _cartePlayTimer = null;
let _carteAnimFrames = {};
// personId → rAF id
async function loadCarte() {
	var _window$google;
	const container = document.getElementById("carte-map");
	if (!container) return;
	// Charger Google Maps si besoin
	if (!((_window$google = window.google) === null || _window$google === void 0 ? void 0 : _window$google.maps)) {
		try {
			const r = await api("GET", "api/maps_key.php");
			if (!r.key) {
				container.innerHTML = `<div class="empty"><div class="empty-icon">🗺️</div><div class="empty-title">${T("carte_no_key")}</div></div>`;
				return;
			}
			await _loadGoogleMaps(r.key);
		} catch {
			container.innerHTML = `<div class="empty"><div class="empty-icon">🗺️</div><div class="empty-title">${T("carte_no_key")}</div></div>`;
			return;
		}
	}
	// Initialiser la carte une seule fois
	if (!_carteMap) {
		container.style.visibility = "hidden";
		const { Map } = await google.maps.importLibrary("maps");
		_carteMap = new Map(container, {
			center: {
				lat: 46.5,
				lng: 2.3
			},
			zoom: 5,
			mapTypeControl: false,
			streetViewControl: false,
			fullscreenControl: false,
			mapId: "DEMO_MAP_ID"
		});
		_carteInfoWindow = new google.maps.InfoWindow();
		// Deux lieux voisins se chevauchent ou se séparent selon le zoom : replacer les photos
		_carteMap.addListener("zoom_changed", () => _renderCarteYear(_carteYear));
	}
	// Charger données
	const [persons, events, lieux] = await Promise.all([
		api("GET", "api/personnes.php"),
		api("GET", "api/evenements.php"),
		api("GET", "api/lieux.php")
	]);
	// Index lieux géocodés — double index : exact + normalisé (sans accents, lowercase)
	_carteLieux = {};
	_carteLieuxNorm = {};
	const _norm = (s) => s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
	lieux.forEach((l) => {
		_carteLieux[l.nom_approx] = l;
		_carteLieuxNorm[_norm(l.nom_approx)] = l;
	});
	// Index déménagements par personne_id
	const demenagements = events.filter((e) => e.type === "demenagement" && e.lieu && e.date_debut);
	const demParPersonne = {};
	demenagements.forEach((e) => {
		const annee = parseInt(e.date_debut);
		(e.personne_ids || []).forEach((pid) => {
			if (!demParPersonne[pid]) demParPersonne[pid] = [];
			demParPersonne[pid].push({
				annee,
				lieu: e.lieu
			});
		});
	});
	Object.values(demParPersonne).forEach((arr) => arr.sort((a, b) => a.annee - b.annee));
	// Index année de mariage par personne_id (premier lien conjoint/fiancailles avec date)
	const marriageYear = {};
	for (const l of _allLiens) {
		if ((l.type === "conjoint" || l.type === "fiancailles") && l.date_debut) {
			const yr = parseInt(l.date_debut);
			if (isNaN(yr)) continue;
			const a = Number(l.personne_a), b = Number(l.personne_b);
			if (!marriageYear[a]) marriageYear[a] = yr;
			if (!marriageYear[b]) marriageYear[b] = yr;
		}
	}
	// Construire les données de timeline par personne
	// Membres directs → depuis la naissance ; conjoints → depuis le mariage
	_carteToutes = persons.filter((p) => inCurrentTree(p.id) && p.lieu_naiss && p.naissance).map((p) => {
		const naissAnnee = parseInt(p.naissance);
		const isDirect = inCurrentTreeDirect(p.id);
		if (!isDirect && !marriageYear[p.id]) return null;
		const showFrom = isDirect ? naissAnnee : marriageYear[p.id];
		return {
			id: p.id,
			prenom: p.prenom,
			nom: p.nom,
			genre: p.genre || "autre",
			generation: Number(p.generation),
			thumb: p.chemin_thumb || null,
			naissAnnee: showFrom,
			decesAnnee: p.deces ? parseInt(p.deces) : null,
			lieuNaiss: p.lieu_naiss,
			deplacements: (demParPersonne[p.id] || []).filter((d) => d.annee >= naissAnnee)
		};
	}).filter(Boolean);
	// Mêmes rangs que les lignes de l'arbre, donc sans tenir compte des lieux manquants
	_carteGens = [...new Set(persons.filter((p) => inCurrentTree(p.id)).map((p) => Number(p.generation)))].sort((a, b) => a - b);
	_filtrerGenerations();
	// Créer un marqueur par personne
	const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");
	_masquerMarqueurs();
	_carteMarkers = {};
	_carteToutes.forEach((p) => {
		const wrapper = document.createElement("div");
		wrapper.style.cssText = "width:0;height:0;position:relative;";
		const av = document.createElement("div");
		av.style.cssText = `position:absolute;width:30px;height:30px;border-radius:50%;border:2px solid #fff;overflow:hidden;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:600;color:#fff;transform:translate(-50%,-50%);`;
		const colors = {
			male: "#5b7fa6",
			female: "#a67b8a",
			autre: "#7c5c3e"
		};
		av.style.background = colors[p.genre] || colors.autre;
		if (p.thumb) {
			const img = document.createElement("img");
			img.src = imgUrl(p.thumb);
			img.style.cssText = "width:100%;height:100%;object-fit:cover;";
			av.appendChild(img);
		} else {
			av.textContent = initials(p);
		}
		wrapper.appendChild(av);
		const marker = new AdvancedMarkerElement({
			map: null,
			title: fullName(p),
			content: wrapper,
			zIndex: 0
		});
		marker.addListener("gmp-click", () => openPerson(p.id));
		_carteMarkers[p.id] = {
			marker,
			wrapper,
			av,
			lat: null,
			lng: null,
			_currentLieu: ""
		};
	});
	_allerAnnee(_carteYearMin);
	// Positionner la carte AVANT d'afficher les marqueurs
	const limites = _limitesCarte();
	if (limites) {
		await new Promise((resolve) => {
			google.maps.event.addListenerOnce(_carteMap, "idle", resolve);
			_carteMap.fitBounds(limites, 60);
		});
	}
	container.style.visibility = "visible";
	_renderCarteYear(_carteYear);
}
// Garde les personnes des N générations les plus anciennes de l'arbre (0 = toutes) ; la frise commence avec elles
function _filtrerGenerations() {
	const nb = Number(document.getElementById("carte-gens").value);
	const gens = nb ? _carteGens.slice(0, nb) : _carteGens;
	_cartePersons = _carteToutes.filter((p) => gens.includes(p.generation));
	const annees = _cartePersons.map((p) => p.naissAnnee).filter(Boolean);
	_carteYearMin = annees.length ? Math.min(...annees) : 1800;
	_carteYearMax = new Date().getFullYear();
}
function onCarteGens() {
	if (!_carteMap) return;
	// carte pas encore chargée : loadCarte lira le choix
	const auDebut = _carteYear === _carteYearMin;
	_filtrerGenerations();
	_masquerMarqueurs();
	_allerAnnee(auDebut ? _carteYearMin : Math.max(_carteYear, _carteYearMin));
	const limites = _limitesCarte();
	if (limites) _carteMap.fitBounds(limites, 60);
	_renderCarteYear(_carteYear);
}
function _masquerMarqueurs() {
	Object.values(_carteAnimFrames).forEach((id) => cancelAnimationFrame(id));
	_carteAnimFrames = {};
	Object.values(_carteMarkers).forEach((m) => {
		m.marker.map = null;
		m.lat = null;
		m.lng = null;
	});
}
function _allerAnnee(annee) {
	_carteYear = annee;
	const slider = document.getElementById("carte-slider");
	if (slider) {
		slider.min = _carteYearMin;
		slider.max = _carteYearMax;
		slider.value = _carteYear;
	}
	_updateCarteYearLabel();
}
// Zone qui englobe tous les lieux des personnes affichées, à partir de naissAnnee (null si aucun)
function _limitesCarte() {
	const allPositions = [];
	const ajouter = (lieu) => {
		const geo = _geoForLieu(lieu);
		if ((geo === null || geo === void 0 ? void 0 : geo.lat) != null) allPositions.push({
			lat: parseFloat(geo.lat),
			lng: parseFloat(geo.lng)
		});
	};
	_cartePersons.forEach((p) => {
		ajouter(_locForPersonAtYear(p, p.naissAnnee).lieu);
		p.deplacements.filter((d) => d.annee >= p.naissAnnee).forEach((d) => ajouter(d.lieu));
	});
	if (!allPositions.length) return null;
	const bounds = new google.maps.LatLngBounds();
	allPositions.forEach((pos) => bounds.extend(pos));
	// Garantir une étendue minimale de ~10 km x 10 km (≈ 0.045° de chaque côté)
	const MIN_DELTA = .045;
	const ne = bounds.getNorthEast(), sw = bounds.getSouthWest();
	const cLat = (ne.lat() + sw.lat()) / 2, cLng = (ne.lng() + sw.lng()) / 2;
	if (ne.lat() - sw.lat() < MIN_DELTA * 2) {
		bounds.extend({
			lat: cLat + MIN_DELTA,
			lng: cLng
		});
		bounds.extend({
			lat: cLat - MIN_DELTA,
			lng: cLng
		});
	}
	if (ne.lng() - sw.lng() < MIN_DELTA * 2) {
		bounds.extend({
			lat: cLat,
			lng: cLng + MIN_DELTA
		});
		bounds.extend({
			lat: cLat,
			lng: cLng - MIN_DELTA
		});
	}
	return bounds;
}
function _loadGoogleMaps(key) {
	return new Promise((resolve, reject) => {
		var _window$google2;
		if ((_window$google2 = window.google) === null || _window$google2 === void 0 ? void 0 : _window$google2.maps) {
			resolve();
			return;
		}
		window._gmapsCallback = resolve;
		const s = document.createElement("script");
		s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&callback=_gmapsCallback&loading=async`;
		s.onerror = reject;
		document.head.appendChild(s);
	});
}
function _geoForLieu(lieu) {
	if (!lieu) return null;
	const direct = _carteLieux[lieu];
	if ((direct === null || direct === void 0 ? void 0 : direct.lat) != null) return direct;
	const norm = lieu.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
	return _carteLieuxNorm[norm] || null;
}
function _locForPersonAtYear(p, year) {
	if (year < p.naissAnnee) return null;
	let lieu = p.lieuNaiss;
	let arrival = p.naissAnnee;
	for (const dep of p.deplacements) {
		var _geoForLieu2;
		if (dep.annee > year) break;
		if (((_geoForLieu2 = _geoForLieu(dep.lieu)) === null || _geoForLieu2 === void 0 ? void 0 : _geoForLieu2.lat) == null) continue;
		// lieu sans position : la personne reste au précédent
		lieu = dep.lieu;
		arrival = dep.annee;
	}
	return {
		lieu,
		arrival
	};
}
// Place les photos qui se cacheraient à l'écran, même si leurs lieux sont différents : chacune prend
// la première place libre vers la droite. Le rang va de gauche à droite : chaque photo dépasse de la suivante.
function _placerPhotos(targets, zoom) {
	const PAS = 15, LIBRE = 12;
	// PAS = demi-photo ; LIBRE un peu moins, car deux lieux voisins ne tombent pas juste sur le pas
	const monde = 256 * 2 ** zoom;
	// largeur du monde en pixels
	const places = [];
	Object.entries(targets).map(([pid, t]) => {
		const s = Math.sin(t.lat * Math.PI / 180);
		return {
			pid: Number(pid),
			arrival: t.arrival,
			shift: 0,
			x: (t.lng + 180) / 360 * monde,
			y: (.5 - Math.log((1 + s) / (1 - s)) / (4 * Math.PI)) * monde
		};
	}).sort((a, b) => a.arrival - b.arrival || a.pid - b.pid).forEach((p) => {
		while (places.some((q) => Math.hypot(q.x + q.shift - p.x - p.shift, q.y - p.y) < LIBRE)) p.shift += PAS;
		places.push(p);
	});
	places.sort((a, b) => a.x + a.shift - b.x - b.shift);
	return Object.fromEntries(places.map((p, i) => [p.pid, {
		shift: p.shift,
		rang: i + 1
	}]));
}
function _renderCarteYear(year) {
	if (!_carteMap) return;
	// Calculer la position cible de chaque personne
	const targets = {};
	// personId → {lat, lng, geo, lieu}
	_cartePersons.forEach((p) => {
		const loc = _locForPersonAtYear(p, year);
		const geo = loc ? _geoForLieu(loc.lieu) : null;
		if ((geo === null || geo === void 0 ? void 0 : geo.lat) != null) targets[p.id] = {
			lat: parseFloat(geo.lat),
			lng: parseFloat(geo.lng),
			geo,
			lieu: loc.lieu,
			arrival: loc.arrival
		};
	});
	const placement = _placerPhotos(targets, _carteMap.getZoom());
	_cartePersons.forEach((p) => {
		const m = _carteMarkers[p.id];
		if (!m) return;
		const t = targets[p.id];
		if (!t) {
			m.marker.map = null;
			m.lat = null;
			m.lng = null;
			m._shift = 0;
			m.av.style.transform = "translate(-50%,-50%)";
			return;
		}
		const toLat = t.lat;
		const toLng = t.lng;
		m._currentLieu = t.geo.nom_normalise || t.lieu;
		const { shift, rang } = placement[p.id];
		m._rang = rang;
		if (m.lat === null) {
			// Première apparition : décalage immédiat
			m._shift = shift;
			m.av.style.transform = shift ? `translate(calc(-50% + ${shift}px),-50%)` : "translate(-50%,-50%)";
			m.marker.position = {
				lat: toLat,
				lng: toLng
			};
			m.marker.zIndex = rang;
			m.marker.map = _carteMap;
			m.lat = toLat;
			m.lng = toLng;
		} else if (m.lat !== toLat || m.lng !== toLng) {
			var _m$_shift;
			// Déménagement : animer position ET décalage
			const fromShift = (_m$_shift = m._shift) !== null && _m$_shift !== void 0 ? _m$_shift : 0;
			m._shift = shift;
			const fromLat = m.lat, fromLng = m.lng;
			m.lat = toLat;
			m.lng = toLng;
			m.marker.zIndex = 1e3 + rang;
			// au-dessus des autres pendant le trajet
			m.marker.map = _carteMap;
			_animateMarker(p.id, fromLat, fromLng, toLat, toLng, fromShift, 600);
		} else {
			// Même position : mettre à jour le décalage immédiatement (en trajet, l'animation s'en charge)
			m._shift = shift;
			if (_carteAnimFrames[p.id]) return;
			m.marker.zIndex = rang;
			m.av.style.transform = shift ? `translate(calc(-50% + ${shift}px),-50%)` : "translate(-50%,-50%)";
		}
	});
}
function _animateMarker(pid, fromLat, fromLng, toLat, toLng, fromShift, duration) {
	if (_carteAnimFrames[pid]) cancelAnimationFrame(_carteAnimFrames[pid]);
	const start = performance.now();
	const m = _carteMarkers[pid];
	if (!m) return;
	function step(now) {
		const t = Math.min((now - start) / duration, 1);
		const ease = t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
		const lat = fromLat + (toLat - fromLat) * ease;
		const lng = fromLng + (toLng - fromLng) * ease;
		const shift = fromShift + (m._shift - fromShift) * ease;
		m.marker.position = {
			lat,
			lng
		};
		m.av.style.transform = shift ? `translate(calc(-50% + ${shift}px),-50%)` : "translate(-50%,-50%)";
		if (t < 1) {
			_carteAnimFrames[pid] = requestAnimationFrame(step);
		} else {
			delete _carteAnimFrames[pid];
			m.marker.zIndex = m._rang;
		}
	}
	_carteAnimFrames[pid] = requestAnimationFrame(step);
}
function onCarteSlider(val) {
	_carteYear = parseInt(val);
	_updateCarteYearLabel();
	_renderCarteYear(_carteYear);
}
function _updateCarteYearLabel() {
	const el = document.getElementById("carte-year-label");
	if (el) el.textContent = _carteYear;
}
function toggleCartePlay() {
	if (!_cartePlaying && _carteYear >= _carteYearMax) {
		// Recommencer depuis le début
		_masquerMarqueurs();
		_allerAnnee(_carteYearMin);
		_renderCarteYear(_carteYear);
	}
	_cartePlaying = !_cartePlaying;
	const btn = document.getElementById("carte-play-btn");
	if (btn) btn.textContent = _cartePlaying ? "⏸" : "▶";
	if (_cartePlaying) _cartePlayStep();
	else clearTimeout(_cartePlayTimer);
}
// Quitter la carte arrête la lecture (elle continuerait sinon à tourner derrière les autres vues)
function _arreterCarte() {
	clearTimeout(_cartePlayTimer);
	_cartePlaying = false;
	const btn = document.getElementById("carte-play-btn");
	if (btn) btn.textContent = "▶";
}
function _cartePlayStep() {
	if (!_cartePlaying) return;
	if (_carteYear >= _carteYearMax) {
		_cartePlaying = false;
		const btn = document.getElementById("carte-play-btn");
		if (btn) btn.textContent = "▶";
		return;
	}
	_carteYear++;
	const slider = document.getElementById("carte-slider");
	if (slider) slider.value = _carteYear;
	_updateCarteYearLabel();
	_renderCarteYear(_carteYear);
	_cartePlayTimer = setTimeout(_cartePlayStep, 200);
}
