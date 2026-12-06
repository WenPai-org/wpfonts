(function (window, document) {
	var parts = (window.WPFontsAdminParts = window.WPFontsAdminParts || {});

	function trim(value) {
		return (value || "").replace(/^\s+|\s+$/g, "");
	}

	function safeFace(value) {
		return String(value || "").replace(/["'\\<>{};]/g, "").replace(/^\s+|\s+$/g, "");
	}

	function allowedCss(url) {
		return /^https:\/\/(?:cn|hk|en|jp|cdn|pro)\.windfonts\.com\/api\/css\?family=wenfeng-[a-z0-9-]+&subset=(?:en|zh-common|zh|full)$/.test(url || "");
	}

	function allowedSpecimen(url) {
		return /^https:\/\/(?:cn|hk|en|jp|cdn|pro)\.windfonts\.com\/fonts-packages\/[a-z0-9-]+\/preview\/(?:preview|card|og|fontpreview)\.(?:webp|png)$/.test(url || "");
	}

	function allowedLicense(url) {
		return /^https:\/\/wenfeng\.org\/license\/[a-z0-9-]+\/$/.test(url || "");
	}

	function pngSibling(url) {
		if (!allowedSpecimen(url) || !/\.webp$/.test(url)) {
			return "";
		}
		return url.replace(/\.webp$/, ".png");
	}

	function specimenShowing(label) {
		if (!label || !label.querySelector) {
			return false;
		}
		var img = label.querySelector("img.wpfonts-specimen");
		return !!(img && !img.hidden && label.classList && !label.classList.contains("is-specimen-missing"));
	}

	function ensureCssLink(url) {
		if (!allowedCss(url) || !document.head) {
			return;
		}
		var existing = document.querySelectorAll("link[data-wpfonts-css]");
		var i;
		for (i = 0; i < existing.length; i++) {
			if (existing[i].getAttribute("data-wpfonts-css") === url) {
				return;
			}
		}
		var link = document.createElement("link");
		link.rel = "stylesheet";
		link.href = url;
		link.setAttribute("data-wpfonts-css", url);
		document.head.appendChild(link);
	}

	function createGlyphController(options) {
		var list = options.list;
		var glyphLabel = options.glyphLabel || "字形预览";
		var glyphSample = options.glyphSample || "永和九年";
		var glyphQueue = [];
		var glyphActive = 0;
		var glyphSeen = {};
		var glyphFaces = {};
		var glyphWait = {};
		var glyphObserver = null;

		function markGlyph(label, face) {
			face = safeFace(face);
			if (!label || !face || specimenShowing(label)) {
				return;
			}
			var stack = '"' + face + '", sans-serif';
			label.setAttribute("data-css-face", face);
			var nodes = label.querySelectorAll(".wpfonts-glyph");
			var i;
			for (i = 0; i < nodes.length; i++) {
				nodes[i].style.fontFamily = stack;
			}
			var text = label.querySelector("span");
			if (!text || text.querySelector(".wpfonts-glyph-sample")) {
				return;
			}
			var note = document.createElement("span");
			note.className = "meta wpfonts-glyph-label";
			note.textContent = glyphLabel;
			var sample = document.createElement("span");
			sample.className = "wpfonts-glyph-sample wpfonts-glyph";
			sample.style.fontFamily = stack;
			sample.textContent = glyphSample;
			text.appendChild(note);
			text.appendChild(sample);
		}

		function loadGlyphCss(url) {
			var controller = window.AbortController ? new window.AbortController() : null;
			var timer = window.setTimeout(function () {
				if (controller) {
					controller.abort();
				}
			}, 5000);
			var opts = {
				credentials: "omit",
				method: "GET"
			};
			if (controller) {
				opts.signal = controller.signal;
			}
			window.fetch(url, opts).then(function (response) {
				if (!response.ok) {
					throw new Error("css");
				}
				return response.text();
			}).then(function (css) {
				var match = /@font-face\s*\{[^}]*font-family\s*:\s*([^;}]+)/i.exec(css || "");
				var face = match ? safeFace(match[1]) : "";
				if (!face) {
					return;
				}
				glyphFaces[url] = face;
				ensureCssLink(url);
				var waiting = glyphWait[url] || [];
				var i;
				for (i = 0; i < waiting.length; i++) {
					markGlyph(waiting[i], face);
				}
				glyphWait[url] = [];
			}).catch(function () {
				glyphFaces[url] = "";
			}).then(function () {
				window.clearTimeout(timer);
				glyphActive--;
				pumpGlyphs();
			});
		}

		function pumpGlyphs() {
			while (glyphActive < 2 && glyphQueue.length) {
				var url = glyphQueue.shift();
				if (!url || !allowedCss(url) || !window.fetch) {
					continue;
				}
				glyphActive++;
				loadGlyphCss(url);
			}
		}

		function queueGlyph(label) {
			var url = label.getAttribute("data-css-url") || "";
			if (!allowedCss(url)) {
				return;
			}
			if (glyphFaces[url]) {
				ensureCssLink(url);
				markGlyph(label, glyphFaces[url]);
				return;
			}
			if (!glyphWait[url]) {
				glyphWait[url] = [];
			}
			glyphWait[url].push(label);
			if (glyphSeen[url]) {
				return;
			}
			glyphSeen[url] = true;
			glyphQueue.push(url);
			pumpGlyphs();
		}

		function watchGlyph(label) {
			if (!label) {
				return;
			}
			if (specimenShowing(label)) {
				return;
			}
			var face = label.getAttribute("data-css-face") || "";
			var url = label.getAttribute("data-css-url") || "";
			if (face) {
				if (allowedCss(url)) {
					ensureCssLink(url);
				}
				markGlyph(label, face);
				return;
			}
			if (!allowedCss(url)) {
				return;
			}
			if (glyphObserver) {
				glyphObserver.observe(label);
				return;
			}
			queueGlyph(label);
		}

		function watchGlyphs() {
			var labels = list.querySelectorAll(".choice");
			var i;
			for (i = 0; i < labels.length; i++) {
				watchGlyph(labels[i]);
			}
		}

		document.addEventListener("error", function (event) {
			var img = event.target;
			if (!img || !img.classList || !img.classList.contains("wpfonts-specimen") || !list.contains(img)) {
				return;
			}
			var label = img.closest ? img.closest(".choice") : null;
			if (!label || !label.classList.contains("is-specimen-missing")) {
				return;
			}
			watchGlyph(label);
		}, true);

		if (window.IntersectionObserver) {
			glyphObserver = new window.IntersectionObserver(function (entries) {
				var i;
				for (i = 0; i < entries.length; i++) {
					if (!entries[i].isIntersecting) {
						continue;
					}
					glyphObserver.unobserve(entries[i].target);
					queueGlyph(entries[i].target);
				}
			}, { root: list, rootMargin: "80px" });
		}

		return {
			markGlyph: markGlyph,
			watchGlyph: watchGlyph,
			watchGlyphs: watchGlyphs
		};
	}

	parts.trim = trim;
	parts.safeFace = safeFace;
	parts.allowedCss = allowedCss;
	parts.allowedSpecimen = allowedSpecimen;
	parts.allowedLicense = allowedLicense;
	parts.pngSibling = pngSibling;
	parts.specimenShowing = specimenShowing;
	parts.ensureCssLink = ensureCssLink;
	parts.createGlyphController = createGlyphController;

	if (document && document.addEventListener) {
		document.addEventListener("click", function (event) {
			var btn = event.target && event.target.closest ? event.target.closest("[data-wpfonts-dismiss-tip]") : null;
			if (!btn) {
				return;
			}
			var tip = btn.closest(".wpfonts-locale-tip");
			if (tip) {
				event.preventDefault();
				tip.hidden = true;
			}
		});
	}
})(window, document);
