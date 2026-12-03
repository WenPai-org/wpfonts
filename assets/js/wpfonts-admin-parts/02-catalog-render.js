(function (window, document) {
	var parts = (window.WPFontsAdminParts = window.WPFontsAdminParts || {});

	function renderCatalogRows(ctx, rows, fromLoadedPage) {
		var list = ctx.list;
		var scope = ctx.scope;
		var selected = ctx.selected;
		list.textContent = "";
		if (!rows || !rows.length) {
			list.hidden = true;
			if (scope) {
				scope.hidden = true;
			}
			return;
		}
		list.hidden = false;
		for (var i = 0; i < rows.length; i++) {
			var row = rows[i];
			if (!row || !row.fontFamily) {
				continue;
			}
			var label = document.createElement("label");
			label.className = "choice" + (selected[row.fontFamily] ? " is-on" : "");
			if (row.cssFace) {
				label.setAttribute("data-css-face", row.cssFace);
			}
			if (row.cssUrl) {
				label.setAttribute("data-css-url", row.cssUrl);
			}
			var cardUrl = parts.allowedSpecimen(row.cardPreviewUrl) ? row.cardPreviewUrl : "";
			if (cardUrl) {
				label.setAttribute("data-card-url", cardUrl);
			}
			if (parts.allowedSpecimen(row.previewUrl)) {
				label.setAttribute("data-preview-url", row.previewUrl);
			}
			var input = document.createElement("input");
			input.type = "checkbox";
			input.name = "wpfonts_settings[families][]";
			input.value = row.fontFamily;
			input.checked = !!selected[row.fontFamily];
			var text = document.createElement("span");
			text.className = "wpfonts-choice-text";
			var title = document.createElement("span");
			title.className = "t wpfonts-glyph";
			title.textContent = row.name || row.fontFamily;
			var meta = document.createElement("span");
			meta.className = "d";
			var token = document.createElement("button");
			token.type = "button";
			token.className = "wpfonts-token";
			token.setAttribute("data-wenpai-copy-text", row.fontFamily);
			token.setAttribute("data-done-label", ctx.copyDone);
			token.setAttribute("title", ctx.copyTitle);
			token.textContent = row.fontFamily;
			meta.appendChild(token);
			if (ctx.previewBase) {
				var pv = document.createElement("a");
				pv.className = "wpfonts-preview-link";
				pv.href = ctx.previewBase + (ctx.previewBase.indexOf("?") === -1 ? "?" : "&") + "wpfonts_preview=" + encodeURIComponent(row.fontFamily);
				pv.target = "_blank";
				pv.rel = "noopener noreferrer";
				pv.textContent = ctx.previewLabel;
				meta.appendChild(pv);
				var src = document.createElement("a");
				src.className = "wpfonts-source-link";
				src.href = "https://app.windfonts.com/fonts/" + encodeURIComponent(String(row.fontFamily).replace(/^wenfeng-/, ""));
				src.target = "_blank";
				src.rel = "noopener noreferrer";
				src.textContent = ctx.sourceLabel;
				meta.appendChild(src);
				if (parts.allowedLicense(row.licenseUrl)) {
					var lic = document.createElement("a");
					lic.className = "wpfonts-license-link";
					lic.href = row.licenseUrl;
					lic.target = "_blank";
					lic.rel = "noopener noreferrer";
					lic.textContent = ctx.licenseLabel;
					meta.appendChild(lic);
				}
			}
			text.appendChild(title);
			text.appendChild(meta);
			label.appendChild(input);
			if (cardUrl) {
				var img = document.createElement("img");
				img.className = "wpfonts-specimen";
				img.alt = row.name || row.fontFamily;
				img.decoding = "async";
				img.loading = "lazy";
				var png = parts.pngSibling(cardUrl);
				if (png) {
					img.setAttribute("data-fallback", png);
				}
				img.src = cardUrl;
				label.appendChild(img);
			}
			label.appendChild(text);
			if (row.cssFace && !cardUrl) {
				ctx.glyphs.markGlyph(label, row.cssFace);
				if (row.cssUrl) {
					parts.ensureCssLink(row.cssUrl);
				}
			}
			list.appendChild(label);
			ctx.glyphs.watchGlyph(label);
		}
		if (scope) {
			scope.hidden = !fromLoadedPage;
		}
		ctx.syncHolds();
	}

	function filterLoadedCatalog(loaded, query) {
		var needle = query.toLowerCase();
		var rows = [];
		for (var i = 0; i < loaded.length; i++) {
			var name = (loaded[i].name || "").toLowerCase();
			var slug = (loaded[i].fontFamily || "").toLowerCase();
			if (name.indexOf(needle) !== -1 || slug.indexOf(needle) !== -1) {
				rows.push(loaded[i]);
			}
		}
		return rows;
	}

	function readLoadedCatalog(list) {
		var node = document.getElementById("wpfonts-catalog-data");
		if (node && node.textContent) {
			try {
				var parsed = JSON.parse(node.textContent);
				if (parsed && parsed.length) {
					return parsed;
				}
			} catch (error) {
				return [];
			}
		}
		var existing = list.querySelectorAll(".choice");
		var rows = [];
		for (var i = 0; i < existing.length; i++) {
			var input = existing[i].querySelector("input");
			var title = existing[i].querySelector(".t");
			if (!input || !input.value) {
				continue;
			}
			var stored = {
				name: title ? title.textContent : input.value,
				fontFamily: input.value
			};
			if (existing[i].getAttribute("data-css-face")) {
				stored.cssFace = existing[i].getAttribute("data-css-face");
			}
			if (existing[i].getAttribute("data-css-url")) {
				stored.cssUrl = existing[i].getAttribute("data-css-url");
			}
			if (existing[i].getAttribute("data-card-url")) {
				stored.cardPreviewUrl = existing[i].getAttribute("data-card-url");
			}
			if (existing[i].getAttribute("data-preview-url")) {
				stored.previewUrl = existing[i].getAttribute("data-preview-url");
			}
			rows.push(stored);
		}
		return rows;
	}

	parts.renderCatalogRows = renderCatalogRows;
	parts.filterLoadedCatalog = filterLoadedCatalog;
	parts.readLoadedCatalog = readLoadedCatalog;
})(window, document);
