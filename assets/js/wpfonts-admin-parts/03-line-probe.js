(function (window, document) {
	var ALLOWED_HOST = /^(?:cn|hk|en|jp|cdn|pro)\.windfonts\.com$/;
	var PING_PATH = "/api/ping";
	var FALLBACK_PATH = "/fonts-packages/ibmps/Regular/en/result.css";
	var TIMEOUT_MS = 5000;

	var root = document.getElementById("wpfonts-line-probe");
	var runBtn = document.getElementById("wpfonts-line-probe-btn");
	var applyBtn = document.getElementById("wpfonts-line-probe-apply");
	var statusEl = document.getElementById("wpfonts-line-probe-status");
	if (!root || !runBtn || !statusEl) {
		return;
	}

	var busyText = root.getAttribute("data-busy") || "";
	var failText = root.getAttribute("data-fail") || "";
	var fastestTpl = root.getAttribute("data-fastest") || "%s";
	var applyTpl = root.getAttribute("data-apply-tpl") || "%s";
	var appliedTpl = root.getAttribute("data-applied") || "%s";
	var running = false;
	var fastestLine = null;

	function nowMs() {
		return window.performance && window.performance.now ? window.performance.now() : Date.now();
	}
	function fmt(tpl, val) {
		return String(tpl || "").replace("%s", String(val || ""));
	}
	function parseEnabledLines() {
		var list;
		try { list = JSON.parse(root.getAttribute("data-lines") || "[]"); } catch (e) { return []; }
		if (!Array.isArray(list)) { return []; }
		return list.filter(function (row) {
			return row && row.enabled === true && ALLOWED_HOST.test(String(row.host || ""));
		}).map(function (row) {
			return { id: String(row.id || ""), label: String(row.label || row.id || ""), host: String(row.host) };
		});
	}

	function timedFetch(url, method) {
		var ctrl = window.AbortController ? new window.AbortController() : null;
		var timedOut = false;
		var timer = window.setTimeout(function () {
			timedOut = true;
			if (ctrl) {
				ctrl.abort();
			}
		}, TIMEOUT_MS);
		var opts = { method: method, mode: "cors", cache: "no-store", credentials: "omit" };
		if (ctrl) {
			opts.signal = ctrl.signal;
		}
		var t0 = nowMs();
		return window.fetch(url, opts).then(function (res) {
			window.clearTimeout(timer);
			return { ok: !!res.ok, status: res.status, ms: Math.max(1, Math.round(nowMs() - t0)) };
		}, function () {
			window.clearTimeout(timer);
			var err = new Error(timedOut ? "timeout" : "network");
			err.timedOut = timedOut;
			throw err;
		});
	}

	function probeFallbackWarm(base) {
		var url = base + FALLBACK_PATH;
		return timedFetch(url, "HEAD").then(function (warm) {
			if (!warm.ok) {
				throw new Error("fallback");
			}
			return timedFetch(url, "HEAD");
		}).then(function (hot) {
			if (!hot.ok) {
				throw new Error("fallback_hot");
			}
			return hot.ms;
		});
	}

	function probeLine(line) {
		var base = "https://" + line.host;
		var pingUrl = base + PING_PATH;
		return timedFetch(pingUrl, "GET").then(function (first) {
			if (first.status === 404) {
				return probeFallbackWarm(base);
			}
			if (!first.ok) {
				throw new Error("ping");
			}
			return timedFetch(pingUrl, "GET").then(function (second) {
				if (!second.ok) {
					throw new Error("ping_hot");
				}
				return second.ms;
			});
		}, function (err) {
			if (err && err.timedOut) {
				throw err;
			}
			return probeFallbackWarm(base);
		}).then(function (ms) {
			return { id: line.id, label: line.label, host: line.host, ok: true, ms: ms };
		}, function () {
			return { id: line.id, label: line.label, host: line.host, ok: false, ms: null };
		});
	}

	function selectRegion(regionId) {
		var radios = document.querySelectorAll('input[name="wpfonts_settings[region]"]');
		var matched = null;
		var i;
		for (i = 0; i < radios.length; i++) {
			if (radios[i].value === regionId && !radios[i].disabled) {
				matched = radios[i];
				break;
			}
		}
		if (!matched) {
			return;
		}
		for (i = 0; i < radios.length; i++) {
			var on = radios[i] === matched;
			radios[i].checked = on;
			var card = radios[i].closest ? radios[i].closest(".choice") : null;
			if (card && card.classList) {
				card.classList.toggle("is-on", on);
			}
		}
		if (typeof window.Event === "function") {
			matched.dispatchEvent(new window.Event("change", { bubbles: true }));
		}
	}

	runBtn.addEventListener("click", function (event) {
		event.preventDefault();
		if (running || !window.fetch) {
			return;
		}
		var lines = parseEnabledLines();
		if (!lines.length) {
			statusEl.hidden = false;
			statusEl.textContent = failText;
			return;
		}
		running = true;
		fastestLine = null;
		runBtn.disabled = true;
		if (applyBtn) {
			applyBtn.hidden = true;
		}
		statusEl.classList.remove("is-ok", "is-bad");
		statusEl.hidden = false;
		statusEl.textContent = busyText;
		var results = [];
		var chain = Promise.resolve();
		lines.forEach(function (line) {
			chain = chain.then(function () {
				return probeLine(line).then(function (res) { results.push(res); });
			});
		});
		chain.then(function () {
			running = false;
			runBtn.disabled = false;
			var okRows = results.filter(function (r) { return r.ok; });
			if (!okRows.length) {
				statusEl.classList.add("is-bad");
				statusEl.textContent = failText;
				return;
			}
			okRows.sort(function (a, b) { return a.ms - b.ms; });
			fastestLine = okRows[0];
			statusEl.textContent = results.map(function (r) {
				return r.ok ? (r.label + " " + r.ms + " ms") : (r.label + " 超时");
			}).join(" · ") + "（" + fmt(fastestTpl, fastestLine.label) + "）";
			if (applyBtn) {
				applyBtn.textContent = fmt(applyTpl, fastestLine.label);
				applyBtn.hidden = false;
			}
		});
	});

	if (applyBtn) {
		applyBtn.addEventListener("click", function (event) {
			event.preventDefault();
			if (fastestLine) {
				selectRegion(fastestLine.id);
				applyBtn.hidden = true;
				statusEl.classList.add("is-ok");
				statusEl.textContent = fmt(appliedTpl, fastestLine.label);
			}
		});
	}
})(window, document);
