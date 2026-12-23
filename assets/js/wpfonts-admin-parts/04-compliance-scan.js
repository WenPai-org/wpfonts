(function (window, document) {
	var root = document.getElementById("wpfonts-compliance-scan");
	var runBtn = document.getElementById("wpfonts-compliance-scan-btn");
	var copyBtn = document.getElementById("wpfonts-compliance-copy-btn");
	var dlBtn = document.getElementById("wpfonts-compliance-download-btn");
	var statusEl = document.getElementById("wpfonts-compliance-status");
	var resultWrap = document.getElementById("wpfonts-compliance-result");
	var metaEl = document.getElementById("wpfonts-compliance-meta");
	var mdEl = document.getElementById("wpfonts-compliance-md");
	if (!root || !runBtn || !statusEl || !resultWrap || !mdEl) {
		return;
	}

	var cfg = window.wpfontsCompliance || {};
	var busy = false;
	var busyText = root.getAttribute("data-busy") || "正在扫描当前主题字体合规状态…";
	var failText = root.getAttribute("data-fail") || "扫描失败，请稍后重试。";
	var copiedText = root.getAttribute("data-copied") || "已复制 Markdown 清单";

	function setStatus(text) {
		statusEl.hidden = !text;
		if (text) {
			statusEl.textContent = text;
		}
	}

	function formatMeta(data) {
		var parts = [];
		var total = data && data.summary && typeof data.summary.total === "number" ? data.summary.total : (data && data.detectedCount ? data.detectedCount : 0);
		parts.push("检测字体：" + total + " 款");
		if (data && data.source === "remote_api") {
			var fp = data.attestation && data.attestation.publicKeyFingerprint ? data.attestation.publicKeyFingerprint : "";
			if (data.attestation && data.attestation.signed && fp) {
				parts.push("来源：文风云在线接口（Ed25519 公钥指纹 " + fp + "）");
			} else {
				parts.push("来源：文风云在线接口");
			}
		} else {
			parts.push("来源：本地目录离线兜底（未附加远端 Ed25519 签章）");
		}
		return parts.join(" · ");
	}

	runBtn.addEventListener("click", function (event) {
		event.preventDefault();
		if (busy || !cfg.ajaxUrl || !cfg.nonce || !window.fetch || !window.FormData) {
			if (!busy) {
				setStatus(failText);
			}
			return;
		}
		busy = true;
		runBtn.disabled = true;
		setStatus(busyText);
		var body = new window.FormData();
		body.append("action", "wpfonts_compliance_scan");
		body.append("_ajax_nonce", cfg.nonce);

		window.fetch(cfg.ajaxUrl, {
			method: "POST",
			credentials: "same-origin",
			body: body
		}).then(function (res) {
			return res.json();
		}).then(function (payload) {
			busy = false;
			runBtn.disabled = false;
			if (!payload || !payload.success || !payload.data) {
				setStatus((payload && payload.data && payload.data.message) || failText);
				return;
			}
			var data = payload.data;
			mdEl.value = String(data.markdownReport || "");
			if (metaEl) {
				metaEl.textContent = formatMeta(data);
			}
			resultWrap.hidden = false;
			if (copyBtn) {
				copyBtn.hidden = !mdEl.value;
			}
			if (dlBtn) {
				dlBtn.hidden = !mdEl.value;
			}
			setStatus("");
		}).catch(function () {
			busy = false;
			runBtn.disabled = false;
			setStatus(failText);
		});
	});

	if (copyBtn) {
		copyBtn.addEventListener("click", function (event) {
			event.preventDefault();
			var text = mdEl.value || "";
			if (!text) {
				return;
			}
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(function () {
					setStatus(copiedText);
				}).catch(function () {
					mdEl.select();
					setStatus(copiedText);
				});
			} else {
				mdEl.select();
				try { document.execCommand("copy"); } catch (e) {}
				setStatus(copiedText);
			}
		});
	}

	if (dlBtn) {
		dlBtn.addEventListener("click", function (event) {
			event.preventDefault();
			var text = mdEl.value || "";
			if (!text || !window.Blob || !window.URL || !window.URL.createObjectURL) {
				return;
			}
			var blob = new window.Blob([text], { type: "text/markdown;charset=utf-8" });
			var url = window.URL.createObjectURL(blob);
			var link = document.createElement("a");
			link.href = url;
			link.download = "WINDFONTS-COMPLIANCE.md";
			document.body.appendChild(link);
			link.click();
			document.body.removeChild(link);
			window.URL.revokeObjectURL(url);
		});
	}
})(window, document);
