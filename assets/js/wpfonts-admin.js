(function () {
	var input = document.getElementById("wpfonts-package-file");
	var zone = document.getElementById("wpfonts-install-zone");
	var form = document.getElementById("wpfonts-install-form");
	var status = document.getElementById("wpfonts-install-status");
	if (!input || !zone || !form) {
		return;
	}

	function isPackOrZip(file) {
		return !!(file && /\.(?:wfpack|zip)$/i.test(file.name));
	}

	var busy = false;

	function install() {
		var file = input.files && input.files[0];
		if (busy || !isPackOrZip(file)) {
			return;
		}
		busy = true;
		if (status) {
			status.hidden = false;
			status.textContent = status.getAttribute("data-busy") || "";
		}
		zone.classList.add("is-busy");
		form.submit();
	}

	// kit .wenpai-file local mode keeps input.files synced on drop and
	// fires wenpai:file-select on the root; change covers picker picks.
	var fileRoot = input.closest(".wenpai-file");
	if (fileRoot) {
		fileRoot.addEventListener("wenpai:file-select", install);
	}
	input.addEventListener("change", install);
})();

(function () {
	function revealSpecimen(img) {
		var next = img.getAttribute("data-fallback") || "";
		if (next) {
			img.removeAttribute("data-fallback");
			img.setAttribute("src", next);
			return;
		}
		img.hidden = true;
		var wrap = img.closest ? img.closest(".wpfonts-specimen-wrap, .choice") : null;
		if (!wrap) {
			wrap = img.parentNode;
		}
		if (!wrap) {
			return;
		}
		if (wrap.classList) {
			wrap.classList.add("is-specimen-missing");
		}
		var fallback = wrap.querySelector(".wpfonts-specimen-fallback");
		if (fallback) {
			fallback.hidden = false;
		}
	}

	document.addEventListener("error", function (event) {
		var img = event.target;
		if (!img || !img.getAttribute || !img.classList || !img.classList.contains("wpfonts-specimen")) {
			return;
		}
		revealSpecimen(img);
	}, true);
})();

(function () {
	var parts = window.WPFontsAdminParts || {};
	var root = document.getElementById("wpfonts-catalog");
	var search = document.getElementById("wpfonts-catalog-search");
	var family = document.getElementById("wenpai-f-wpfonts_settings-family") || document.getElementById("wpfonts-family");
	var list = document.getElementById("wpfonts-catalog-list");
	var status = document.getElementById("wpfonts-catalog-status");
	var scope = document.getElementById("wpfonts-catalog-scope");
	if (!root || !list || !family || !parts.createGlyphController || !parts.renderCatalogRows) {
		return;
	}

	var cfg = window.wpfontsCatalog || {};
	var loadingText = root.getAttribute("data-loading") || "";
	var failText = root.getAttribute("data-fail") || "";
	var emptyText = root.getAttribute("data-empty") || "";
	var updatingText = root.getAttribute("data-updating") || "";
	var updatedText = root.getAttribute("data-updated") || "";
	var staleText = root.getAttribute("data-stale") || "";
	var refreshBtn = document.getElementById("wpfonts-catalog-refresh");
	var loaded = [];
	var refreshing = false;
	var selected = {};
	var holds = document.getElementById("wpfonts-family-holds");

	var glyphs = parts.createGlyphController({
		list: list,
		glyphLabel: root.getAttribute("data-glyph") || "字形预览",
		glyphSample: root.getAttribute("data-glyph-sample") || "永和九年"
	});

	function rememberSelected() {
		var nodes = document.querySelectorAll('input[name="wpfonts_settings[families][]"]');
		var i;
		for (i = 0; i < nodes.length; i++) {
			if (nodes[i].type === "hidden" || nodes[i].checked) {
				selected[nodes[i].value] = true;
			}
		}
	}

	function syncHolds() {
		if (!holds) {
			return;
		}
		holds.textContent = "";
		var visible = {};
		var boxes = list.querySelectorAll('input[type="checkbox"]');
		var i;
		for (i = 0; i < boxes.length; i++) {
			visible[boxes[i].value] = true;
		}
		var token;
		for (token in selected) {
			if (!Object.prototype.hasOwnProperty.call(selected, token) || !selected[token] || visible[token]) {
				continue;
			}
			var input = document.createElement("input");
			input.type = "hidden";
			input.name = "wpfonts_settings[families][]";
			input.value = token;
			holds.appendChild(input);
		}
	}

	function paint() {
		var boxes = list.querySelectorAll('input[type="checkbox"]');
		var i;
		for (i = 0; i < boxes.length; i++) {
			var on = !!selected[boxes[i].value];
			boxes[i].checked = on;
			var label = boxes[i].closest ? boxes[i].closest(".choice") : null;
			if (label) {
				label.classList.toggle("is-on", on);
			}
		}
		syncHolds();
	}

	function setStatus(text, show) {
		if (!status) {
			return;
		}
		status.hidden = !show;
		if (show) {
			status.textContent = text;
		}
	}

	var renderCtx = {
		list: list,
		scope: scope,
		selected: selected,
		glyphs: glyphs,
		syncHolds: syncHolds,
		previewBase: root.getAttribute("data-preview-base") || "",
		previewLabel: root.getAttribute("data-preview-label") || "前台预览",
		sourceLabel: root.getAttribute("data-source-label") || "字体详情",
		licenseLabel: root.getAttribute("data-license-label") || "授权协议",
		copyDone: root.getAttribute("data-copy-done") || "已复制",
		copyTitle: root.getAttribute("data-copy-title") || "点击复制"
	};

	function render(rows, fromLoadedPage) {
		parts.renderCatalogRows(renderCtx, rows, fromLoadedPage);
	}

	function finishRefresh(message, fonts) {
		refreshing = false;
		if (refreshBtn) {
			refreshBtn.disabled = false;
		}
		if (fonts && fonts.length) {
			loaded = fonts;
		}
		var query = search ? parts.trim(search.value) : "";
		var view = query ? parts.filterLoadedCatalog(loaded, query) : loaded;
		render(view, !!query && view.length > 0);
		if (!loaded.length) {
			list.hidden = true;
		}
		setStatus(message, !!message);
	}

	if (refreshBtn) {
		refreshBtn.addEventListener("click", function (event) {
			event.preventDefault();
			if (refreshing) {
				return;
			}
			refreshing = true;
			refreshBtn.disabled = true;
			setStatus(updatingText, true);
			if (!cfg.ajaxUrl || !cfg.nonce || !window.fetch || !window.FormData) {
				finishRefresh(loaded.length ? staleText : failText, null);
				return;
			}
			var body = new window.FormData();
			body.append("action", "wpfonts_catalog");
			body.append("_ajax_nonce", cfg.nonce);
			body.append("refresh", "1");
			window.fetch(cfg.ajaxUrl, {
				method: "POST",
				credentials: "same-origin",
				body: body
			}).then(function (response) {
				return response.json();
			}).then(function (payload) {
				var data = payload && payload.data ? payload.data : {};
				var fonts = data && data.fonts;
				if (payload && payload.success && fonts && fonts.length) {
					finishRefresh(data.message || updatedText, fonts);
					return;
				}
				if (fonts && fonts.length) {
					finishRefresh(data.message || staleText, fonts);
					return;
				}
				finishRefresh(loaded.length ? (data.message || staleText) : ((data && data.message) || failText), null);
			}).catch(function () {
				finishRefresh(loaded.length ? staleText : failText, null);
			});
		});
	}

	list.addEventListener("change", function (event) {
		var target = event.target;
		if (!target || target.name !== "wpfonts_settings[families][]") {
			return;
		}
		if (target.checked) {
			selected[target.value] = true;
		} else {
			delete selected[target.value];
		}
		paint();
	});

	family.addEventListener("input", function () {
		paint();
	});

	if (search) {
		search.addEventListener("keydown", function (event) {
			if (event.key === "Enter") {
				event.preventDefault();
			}
		});
		var timer = 0;
		search.addEventListener("input", function () {
			var query = parts.trim(search.value);
			if (timer) {
				window.clearTimeout(timer);
			}
			if (!query) {
				render(loaded, false);
				setStatus("", false);
				return;
			}
			var local = parts.filterLoadedCatalog(loaded, query);
			if (local.length) {
				render(local, true);
				setStatus("", false);
			} else {
				list.hidden = true;
				if (scope) {
					scope.hidden = true;
				}
				setStatus(loadingText, true);
			}
			if (!cfg.ajaxUrl || !cfg.nonce || !window.fetch || !window.FormData) {
				if (!local.length) {
					setStatus(emptyText || failText, true);
				}
				return;
			}
			timer = window.setTimeout(function () {
				var body = new window.FormData();
				body.append("action", "wpfonts_catalog");
				body.append("_ajax_nonce", cfg.nonce);
				body.append("page", "1");
				body.append("search", query);
				window.fetch(cfg.ajaxUrl, {
					method: "POST",
					credentials: "same-origin",
					body: body
				}).then(function (response) {
					return response.json();
				}).then(function (payload) {
					if (parts.trim(search.value) !== query) {
						return;
					}
					var fonts = payload && payload.success && payload.data ? payload.data.fonts : null;
					if (!fonts) {
						if (!local.length) {
							list.hidden = true;
							setStatus(failText, true);
						}
						return;
					}
					if (!fonts.length) {
						list.hidden = true;
						if (scope) {
							scope.hidden = true;
						}
						setStatus(emptyText, true);
						return;
					}
					render(fonts, false);
					setStatus("", false);
				}).catch(function () {
					if (parts.trim(search.value) !== query) {
						return;
					}
					if (!local.length) {
						list.hidden = true;
						setStatus(failText, true);
					}
				});
			}, 400);
		});
	}

	loaded = parts.readLoadedCatalog(list);
	rememberSelected();
	paint();
	glyphs.watchGlyphs();
})();
