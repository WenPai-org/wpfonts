(function (document) {
	if (!document || !document.querySelectorAll) {
		return;
	}
	var links = document.querySelectorAll('link[data-wpfonts-async-css="1"]');
	function activate(link) {
		if (link && link.media !== "all") {
			link.media = "all";
		}
	}
	for (var i = 0; i < links.length; i++) {
		var link = links[i];
		if (link.sheet) {
			activate(link);
		} else if (link.addEventListener) {
			link.addEventListener("load", function () {
				activate(this);
			});
			link.addEventListener("error", function () {
				activate(this);
			});
		} else {
			activate(link);
		}
	}
})(document);
