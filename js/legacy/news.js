// Fichier généré par « npm run legacy » à partir de js/news.js : ne pas modifier
async function loadNews(offset = 0) {
	const el = document.getElementById("news-result");
	if (offset === 0) el.innerHTML = `<p style="font-size:.8rem;color:var(--ink3);">${T("news_loading")}</p>`;
	try {
		const arbreParam = _currentArbreId ? `&arbre_id=${encodeURIComponent(_currentArbreId)}` : "";
		const logs = await api("GET", `api/news.php?limit=20&offset=${offset}${arbreParam}`);
		if (offset === 0 && !logs.length) {
			el.innerHTML = `<p style="font-size:.8rem;color:var(--ink3);font-style:italic;">${T("news_empty")}</p>`;
			return;
		}
		const actionColor = {
			ajout: "#2a7a2a",
			modification: "#1a6eb5",
			suppression: "#c44"
		};
		const hashMap = {
			personne: "person",
			evenement: "event",
			anecdote: "anecdote",
			tresor: "tresor",
			recette: "recette",
			auto: "auto",
			lien: "person"
		};
		const rows = logs.map((log, i) => {
			const date = new Date(log.created_at).toLocaleDateString(currentLang, {
				day: "2-digit",
				month: "2-digit",
				year: "numeric"
			});
			const color = actionColor[log.action] || "#888";
			const hash = hashMap[log.type];
			const href = hash && log.object_id && log.action !== "suppression" ? `#${hash}/${log.object_id}` : null;
			const border = i < logs.length - 1 ? "border-bottom:1px solid var(--border);" : "";
			const phrase = newsPhrase(log);
			const inner = `<span class="nr-dot" style="color:${color};">●</span>
        <span class="nr-phrase">${encodeHTML(phrase)}</span>
        <span class="nr-author">${encodeHTML(log.auteur || "")}</span>
        <span class="nr-date">${date}</span>`;
			return href ? `<a href="${href}" class="news-row" style="${border}text-decoration:none;color:inherit;cursor:pointer;">${inner}</a>` : `<div class="news-row" style="${border}">${inner}</div>`;
		}).join("");
		if (offset === 0) {
			el.innerHTML = `<div id="news-rows">${rows}</div>`;
		} else {
			var _document$getElementB;
			document.getElementById("news-rows").insertAdjacentHTML("beforeend", rows);
			(_document$getElementB = document.getElementById("news-more")) === null || _document$getElementB === void 0 ? void 0 : _document$getElementB.remove();
		}
		if (logs.length === 20) {
			el.insertAdjacentHTML("beforeend", `<button id="news-more" class="btn-secondary" onclick="loadNews(${offset + 20})" style="margin-top:.8rem;font-size:.78rem;">${T("news_load_more")}</button>`);
		}
	} catch (e) {
		el.innerHTML = "";
		toast(e.message, "error");
	}
}
function newsPhrase(log) {
	const desc = log.description;
	if (desc.startsWith("Photo : ")) {
		const tpl = T("news_phrase_photo");
		return tpl.includes("{0}") ? tpl.replace("{0}", () => desc.slice(8)) : desc.slice(8);
	}
	const tpl = T(`news_${log.action}_${log.type}`);
	return tpl.includes("{0}") ? tpl.replace("{0}", () => desc) : desc;
}
