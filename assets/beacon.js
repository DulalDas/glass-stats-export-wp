(function () {
	if (!window.GSE || navigator.doNotTrack === '1') { return; }
	var d = new FormData();
	d.append('p', location.pathname);
	d.append('r', document.referrer || '');
	if (navigator.sendBeacon) { navigator.sendBeacon(GSE.url, d); }
	else { fetch(GSE.url, { method: 'POST', body: d, keepalive: true }); }
})();
