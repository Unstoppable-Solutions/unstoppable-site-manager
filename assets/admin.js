/* Unstoppable Site Manager admin. Bulk jobs run one site per request, in sequence. */
(function () {
	'use strict';
	var cfg = window.USMD || {};

	/* ---------- AJAX ----------
	 * WordPress security tokens (nonces) expire after 12-24 hours. A dashboard left
	 * open that long would get "-1" (HTTP 403) for every site, so on that answer we
	 * fetch a fresh token once and repeat the request. Shared with plugins.js. */
	var tokenRequest = null;
	function freshNonce() {
		if (!tokenRequest) {
			var b = new FormData();
			b.append('action', 'usmd_nonce');
			tokenRequest = fetch(cfg.ajax, { method: 'POST', body: b, credentials: 'same-origin' })
				.then(function (r) { return r.json().catch(function () { return null; }); })
				.then(function (j) {
					tokenRequest = null;
					if (j && j.success && j.data && j.data.nonce) { cfg.nonce = j.data.nonce; return j.data.nonce; }
					throw new Error('expired');
				}, function (e) { tokenRequest = null; throw e; });
		}
		return tokenRequest;
	}
	var expiredShown = false;
	function loginExpired() {
		var msg = (cfg.i18n && cfg.i18n.expired) || 'Your WordPress login has expired. Reload this page and sign in again.';
		if (!expiredShown) {
			expiredShown = true;
			var wrap = document.querySelector('.wrap') || document.body;
			var n = document.createElement('div');
			n.className = 'notice notice-error usmd-expired';
			var p = document.createElement('p');
			p.textContent = msg + ' ';
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button';
			btn.textContent = (cfg.i18n && cfg.i18n.reload) || 'Reload page';
			btn.addEventListener('click', function () { window.location.reload(); });
			p.appendChild(btn);
			n.appendChild(p);
			wrap.insertBefore(n, wrap.firstChild);
		}
		return new Response(JSON.stringify({ success: false, data: { message: msg, expired: true } }), { status: 200, headers: { 'Content-Type': 'application/json' } });
	}
	/** POST a FormData body that carries the nonce; renews an expired nonce once. */
	function send(body) {
		var go = function () { return fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' }); };
		return go().then(function (r) {
			// 403 "-1": the nonce expired. 400 "0": signed out (no AJAX action for visitors).
			if (r.status !== 403 && r.status !== 400) { return r; }
			return r.clone().text().then(function (t) {
				t = t.trim();
				if (!((r.status === 403 && t === '-1') || (r.status === 400 && t === '0'))) { return r; }
				return freshNonce().then(function (n) { body.set('nonce', n); return go(); }, loginExpired);
			});
		});
	}
	window.USMDSend = send;

	function post(action, data) {
		var body = new FormData();
		body.append('action', 'usmd_' + action);
		body.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) {
			var v = data[k];
			if (Array.isArray(v)) { v.forEach(function (x) { body.append(k + '[]', x); }); } else { body.append(k, v); }
		});
		return send(body)
			.then(function (r) { return r.json().catch(function () { return { success: false, data: { message: 'HTTP ' + r.status + ' (not JSON)' } }; }); })
			.catch(function (e) { return { success: false, data: { message: e.message } }; });
	}

	/* ---------- Progress panel: one site at a time, with a bar, counts and a problems list ----------
	 * Shared with plugins.js through window.USMDProgress. Built with textContent only (no HTML injection). */
	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined) { n.textContent = text; }
		return n;
	}
	function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
	/* One site's update results: a line per plugin, theme or WordPress, failures first with the reason and Try again. */
	function updateBlock(siteId, name, items, siteError, reason, cache) {
		var failed = (items || []).filter(function (i) { return i.result === 'failed'; });
		var c = { updated: 0, failed: failed.length, up_to_date: 0 };
		(items || []).forEach(function (i) { if (i.result === 'updated') { c.updated++; } if (i.result === 'up_to_date') { c.up_to_date++; } });
		var bad = !!siteError || c.failed > 0;
		var block = el('details', 'usmd-upd-site' + (bad ? ' has-failed' : ''));
		block.setAttribute('data-site-block', siteId);
		if (bad) { block.open = true; }
		var sum = el('summary');
		sum.appendChild(el('span', 'usmd-upd-mark', bad ? '✕' : '✓'));
		sum.appendChild(el('strong', '', name));
		var parts = [];
		if (siteError) { parts.push('could not be updated'); }
		if (c.updated) { parts.push(c.updated + ' updated'); }
		if (c.failed) { parts.push(c.failed + ' failed'); }
		if (c.up_to_date) { parts.push(c.up_to_date + ' already up to date'); }
		sum.appendChild(el('span', 'usmd-muted', ' — ' + (parts.join(', ') || 'nothing to update')));
		block.appendChild(sum);
		if (siteError) { block.appendChild(el('p', 'usmd-upd-reason', reason || siteError)); }
		var ul = el('ul', 'usmd-upd-items');
		(items || []).forEach(function (i) {
			var li = el('li', 'is-' + i.result);
			li.appendChild(el('span', 'usmd-upd-mark', i.result === 'updated' ? '✓' : (i.result === 'failed' ? '✕' : '–')));
			li.appendChild(el('strong', '', i.name));
			li.appendChild(el('span', 'usmd-muted', ' ' + (i.result === 'updated' ? i.from + ' → ' + i.to : (i.result === 'up_to_date' ? (i.from ? i.from + ', ' : '') + 'already up to date' : 'still ' + i.from))));
			if (i.result === 'failed') { li.appendChild(el('span', 'usmd-upd-reason', i.reason || i.error || 'failed')); }
			ul.appendChild(li);
		});
		if ((items || []).length) { block.appendChild(ul); }
		if (cache && cache.length) { block.appendChild(el('p', 'usmd-upd-cache usmd-muted', 'Cache cleared afterwards: ' + cache.join(', '))); }
		if (failed.length) {
			var retry = el('button', 'button button-small usmd-update-retry', 'Try again (' + failed.length + ')');
			retry.type = 'button';
			retry.dataset.site = siteId;
			retry.dataset.items = JSON.stringify(failed.map(function (i) { return i.key; }));
			retry.dataset.inline = '1';
			block.appendChild(retry);
		}
		return block;
	}

	var Progress = (function () {
		var root = document.getElementById('usmd-progress');
		function reset(kind) {
			root.textContent = '';
			root.hidden = false;
			root.className = 'usmd-progress ' + kind;
		}
		function closeButton() {
			var x = el('button', 'usmd-prog-close', '×');
			x.type = 'button';
			x.setAttribute('aria-label', 'Close');
			x.addEventListener('click', function () { root.hidden = true; });
			return x;
		}
		return {
			/* A single message, e.g. one site's error or "nothing to do". kind: info | ok | bad */
			note: function (text, kind) {
				if (!root) { return; }
				reset('is-note is-' + (kind || 'info'));
				var head = el('div', 'usmd-prog-head');
				head.appendChild(el('span', 'usmd-prog-icon', kind === 'bad' ? '⚠' : (kind === 'ok' ? '✓' : 'ℹ')));
				head.appendChild(el('span', 'usmd-prog-title', text));
				head.appendChild(closeButton());
				root.appendChild(head);
			},
			/* A run over many sites. verb is what happens to each, e.g. "Checking", "Updating". */
			start: function (title, total, verb) {
				var run = { ok: 0, bad: 0, done: 0, problems: [] };
				if (!root) { return { now: function () {}, result: function () {}, finish: function () {} }; }
				reset('is-running');
				root.setAttribute('role', 'status');
				var head = el('div', 'usmd-prog-head');
				var spin = el('span', 'usmd-prog-spinner'); spin.setAttribute('aria-hidden', 'true');
				var titleEl = el('span', 'usmd-prog-title', title);
				var count = el('span', 'usmd-prog-count', '0 / ' + total);
				var close = closeButton(); close.hidden = true;
				head.appendChild(spin); head.appendChild(titleEl); head.appendChild(count); head.appendChild(close);
				var bar = el('progress', 'usmd-prog-bar'); bar.max = total; bar.value = 0;
				var nowEl = el('div', 'usmd-prog-now');
				var stats = el('div', 'usmd-prog-stats');
				var okEl = el('span', 'usmd-prog-ok', '✓ 0 OK');
				var badEl = el('span', 'usmd-prog-bad', ''); badEl.hidden = true;
				var lastEl = el('span', 'usmd-prog-last');
				stats.appendChild(okEl); stats.appendChild(badEl); stats.appendChild(lastEl);
				var probs = el('details', 'usmd-prog-problems'); probs.hidden = true;
				var probSum = el('summary'); var probList = el('ul');
				probs.appendChild(probSum); probs.appendChild(probList);
				// Updates: what happened on each site, plugin by plugin (failures first).
				var sitesEl = el('div', 'usmd-prog-sites'); sitesEl.hidden = true;
				var tot = { updated: 0, failed: 0, up_to_date: 0, skipped: 0 };
				[head, bar, nowEl, stats, probs, sitesEl].forEach(function (n) { root.appendChild(n); });
				run.siteBlock = function (siteId, name, items, siteError, reason, cache) {
					sitesEl.hidden = false;
					var old = sitesEl.querySelector('[data-site-block="' + siteId + '"]');
					var block = updateBlock(siteId, name, items, siteError, reason, cache);
					if (old) { old.replaceWith(block); } else if (block.classList.contains('has-failed')) { sitesEl.insertBefore(block, sitesEl.firstChild); } else { sitesEl.appendChild(block); }
				};

				run.now = function (name) {
					nowEl.textContent = '';
					nowEl.appendChild(document.createTextNode((verb || 'Working on') + ' '));
					nowEl.appendChild(el('strong', '', name));
					nowEl.appendChild(document.createTextNode('…'));
				};
				run.result = function (name, good, detail, info) {
					run.done++;
					if (info) {
						if (info.items) { info.items.forEach(function (i) { if (tot[i.result] !== undefined) { tot[i.result]++; } }); }
						if (info.error) { tot.skipped++; }
						run.siteBlock(info.site, name, info.items || [], info.error, info.reason, info.cache);
					}
					if (good) { run.ok++; } else {
						run.bad++;
						run.problems.push(name);
						var li = el('li'); li.appendChild(el('strong', '', name)); li.appendChild(document.createTextNode(' — ' + (detail || 'failed')));
						probList.appendChild(li);
						probSum.textContent = plural(run.bad, 'problem', 'problems') + ' — show details';
						probs.hidden = !!info; // Updates: the per-site list already says it, with reasons.
						badEl.hidden = false;
						badEl.textContent = '⚠ ' + plural(run.bad, 'problem', 'problems');
					}
					okEl.textContent = '✓ ' + run.ok + ' OK';
					count.textContent = run.done + ' / ' + total;
					bar.value = run.done;
					lastEl.textContent = '';
					lastEl.className = 'usmd-prog-last ' + (good ? 'is-ok' : 'is-bad');
					lastEl.appendChild(el('strong', '', name));
					lastEl.appendChild(document.createTextNode(': ' + (detail || (good ? 'OK' : 'failed'))));
				};
				run.finish = function (doneTitle) {
					root.className = 'usmd-progress is-done ' + (run.bad ? 'is-bad' : 'is-ok');
					spin.className = 'usmd-prog-icon';
					spin.textContent = run.bad ? '⚠' : '✓';
					var updTitle = '';
					if (!sitesEl.hidden) {
						var bits = [plural(tot.updated, 'update', 'updates') + ' installed'];
						if (tot.failed) { bits.push(tot.failed + ' failed'); }
						if (tot.up_to_date) { bits.push(tot.up_to_date + ' already up to date'); }
						if (tot.skipped) { bits.push(plural(tot.skipped, 'site', 'sites') + ' could not be updated'); }
						updTitle = 'Done: ' + plural(run.done, 'site', 'sites') + ' — ' + bits.join(', ');
					}
					titleEl.textContent = doneTitle || updTitle || (run.bad ? 'Done: ' + run.ok + ' OK, ' + plural(run.bad, 'problem', 'problems') : 'Done: all ' + plural(run.ok, 'site', 'sites') + ' OK');
					nowEl.textContent = '';
					lastEl.textContent = '';
					close.hidden = false;
					if (run.bad && sitesEl.hidden) { probs.open = true; }
				};
				return run;
			}
		};
	})();
	window.USMDProgress = Progress;
	function log(line, kind) { Progress.note(line, kind); }

	function cardFor(id) { return document.querySelector('.usmd-card[data-id="' + id + '"]'); }
	function nameOf(id) { var c = cardFor(id); var n = c && c.querySelector('.usmd-card-name'); return n ? n.textContent : 'Site ' + id; }

	/* ---------- one-click login: WP Admin opens the client's wp-admin already signed in ----------
	 * The tab is opened straight away (inside the click, so pop-up blockers allow it), then pointed at the
	 * single-use login link once the site has issued one. Ctrl/Cmd/middle-click keeps the plain wp-admin link. */
	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1), n = 0;
		return String(str || '').replace(/%(\d+\$)?s/g, function (m, pos) { return args[pos ? parseInt(pos, 10) - 1 : n++]; });
	}
	function loginNote(text, kind) {
		if (document.getElementById('usmd-site-status')) { siteStatus(text, kind === 'bad' ? 'bad' : (kind === 'ok' ? 'ok' : 'busy')); return; }
		Progress.note(text, kind);
	}
	function siteName(id) {
		var h = document.querySelector('.usmd-site-head h1');
		return cardFor(id) ? nameOf(id) : (h ? h.textContent : nameOf(id));
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a.usmd-login');
		if (!a || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) { return; }
		e.preventDefault();
		var i18n = cfg.i18n || {};
		var id = a.dataset.site, name = siteName(id), fallback = a.href;
		var win = window.open('', '_blank');
		if (win) {
			try {
				win.opener = null;
				win.document.title = i18n.signingIn || 'Signing in…';
				win.document.body.textContent = fmt(i18n.signingInTo || 'Signing in to %s…', name);
			} catch (err) { /* ignore */ }
		}
		a.classList.add('is-busy');
		a.setAttribute('aria-busy', 'true');
		post('login', { site: id, redirect: a.dataset.redirect || '' }).then(function (res) {
			a.classList.remove('is-busy');
			a.removeAttribute('aria-busy');
			var url = res.success ? res.data.url : ((res.data && res.data.fallback) || fallback);
			if (!/^https?:\/\//i.test(String(url || ''))) { url = fallback; } // Never run a javascript: or data: link here.
			if (!/^https?:\/\//i.test(String(url || ''))) { if (win && !win.closed) { win.close(); } loginNote(name + ': the site returned an unexpected link.', 'bad'); return; }
			if (res.success) {
				loginNote(fmt(i18n.signedIn || 'Opened %1$s signed in as %2$s.', name, res.data.user), 'ok');
			} else {
				loginNote(name + ': ' + fmt(i18n.loginFailed || 'Could not sign in automatically: %s', (res.data && res.data.message) || 'unknown error'), 'bad');
			}
			if (win && !win.closed) {
				win.location.replace(url);
			} else {
				var w2 = window.open(url, '_blank');
				if (w2) { try { w2.opener = null; } catch (err) { /* ignore */ } } else { loginNote(i18n.popup || 'Pop-up blocked.', 'bad'); }
			}
		});
	});

	function replaceCard(id, html) {
		var old = cardFor(id);
		if (!old || !html) { return; }
		var t = document.createElement('div');
		t.innerHTML = html.trim();
		old.replaceWith(t.firstElementChild);
		applyFilter();
	}

	function summarize(res) {
		if (!res.success) { return 'error: ' + (res.data && res.data.message ? res.data.message : 'unknown'); }
		if (res.data && res.data.items && res.data.items.length) {
			var up = res.data.items.filter(function (i) { return i.result === 'updated'; });
			var bad = res.data.items.filter(function (i) { return i.result === 'failed'; });
			var out = [];
			if (up.length) { out.push(up.length <= 3 ? up.map(function (i) { return i.name + ' ' + i.to; }).join(', ') + ' updated' : up.length + ' updated'); }
			if (bad.length) { out.push(bad.map(function (i) { return i.name; }).join(', ') + ' failed'); }
			return out.join('; ') || 'already up to date';
		}
		var c = res.data.counts;
		if (!c) { return 'ok'; }
		var s = c.updated + ' updated';
		if (c.failed) { s += ', ' + c.failed + ' failed (' + res.data.errors.join('; ') + ')'; }
		return s;
	}

	function runOne(act, id, items) {
		var card = cardFor(id);
		if (card) { card.classList.add('is-busy'); }
		var data = { site: id };
		if (items) { data.items = items; }
		return post(act, data).then(function (res) {
			if (res.data && res.data.card) { replaceCard(id, res.data.card); } else if (card) { card.classList.remove('is-busy'); }
			return res;
		});
	}

	/* Runs a job over many sites one after another; one failure never stops the rest.
	   Only one such job at a time, so Refresh all and Update all never hide each other's progress. */
	var bulkBusy = false;
	function bulkButtons() {
		return Array.prototype.filter.call(document.querySelectorAll('#usmd-sync-all, #usmd-update-all, .usmd-section-act'), function (b) { return !!b; });
	}
	function queue(act, ids, button) {
		if (!ids.length) { log('Nothing to do.'); return Promise.resolve(); }
		if (bulkBusy) { log('Another job is still running. Wait for it to finish, or reload the page to stop it.', 'bad'); return Promise.resolve(); }
		bulkBusy = true;
		var locked = bulkButtons().filter(function (b) { return !b.disabled; });
		locked.forEach(function (b) { b.disabled = true; });
		var label = button ? button.textContent : '', doneCount = 0;
		var verb = act === 'update' ? 'Updating' : 'Checking';
		var showCount = function () { if (button) { button.textContent = verb + ' ' + doneCount + ' / ' + ids.length + '…'; } };
		showCount();
		var run = Progress.start((act === 'update' ? 'Updating ' : 'Checking ') + plural(ids.length, 'site', 'sites'), ids.length, verb);
		// Several sites at once: each is its own request and the work happens on the client sites.
		var lanes = Math.min(act === 'refresh' ? 4 : 2, ids.length), next = 0, busy = [];
		function lane() {
			if (next >= ids.length) { return Promise.resolve(); }
			var id = ids[next++], name = nameOf(id);
			busy.push(name);
			run.now(busy.join(', '));
			return runOne(act, id).catch(function (err) {
				return { success: false, data: { message: (err && err.message) || 'error' } };
			}).then(function (res) {
				try {
					busy.splice(busy.indexOf(name), 1);
					var ok = res && res.success && res.data;
					var good = !!ok && !(res.data.counts && res.data.counts.failed);
					var detail = !ok ? (res && res.data && res.data.message) || 'error' : (act === 'update' ? summarize(res) : updatesText(id));
					var info = act === 'update' ? { site: id, items: ok && res.data.items ? res.data.items : [], error: ok ? '' : detail, reason: res && res.data && res.data.reason, cache: ok && res.data.cache ? res.data.cache : [] } : null;
					run.result(name, good, detail, info);
				} catch (err) {
					try { run.result(name, false, 'error: ' + err.message); } catch (e2) { /* keep going */ }
				}
				doneCount++;
				showCount();
				return lane();
			});
		}
		var all = [];
		for (var i = 0; i < lanes; i++) { all.push(lane()); }
		var finish = function () {
			try { run.finish(); } catch (err) { /* the buttons must come back regardless */ }
			bulkBusy = false;
			locked.forEach(function (b) { b.disabled = false; });
			if (button) { button.textContent = label; }
			try { updateSections(); } catch (err) { /* not on this screen */ }
		};
		return Promise.all(all).then(finish, finish);
	}

	/* "2 plugin updates, 1 theme update, WordPress core update" from a card's data. */
	function updatesBreakdown(c) {
		var parts = [], p = parseInt(c.dataset.pluginUpdates, 10) || 0, t = parseInt(c.dataset.themeUpdates, 10) || 0;
		if (p) { parts.push(plural(p, 'plugin update', 'plugin updates')); }
		if (t) { parts.push(plural(t, 'theme update', 'theme updates')); }
		if (c.dataset.coreUpdate === '1') { parts.push('WordPress core update'); }
		return parts.join(', ');
	}

	/* "2 plugin updates, 1 theme update available" / "up to date", read from the refreshed card. */
	function updatesText(id) {
		var c = cardFor(id), n = c ? parseInt(c.dataset.updates, 10) || 0 : 0;
		return n ? updatesBreakdown(c) + ' available' : 'up to date';
	}

	/* ---------- grid filters ---------- */
	var filter = 'all';
	var search = document.getElementById('usmd-search');
	var clientPick = document.getElementById('usmd-client-filter');
	function applyFilter() {
		var q = search ? search.value.trim().toLowerCase() : '';
		var cl = clientPick ? clientPick.value : '0';
		document.querySelectorAll('.usmd-card').forEach(function (c) {
			var show = (!q || c.dataset.search.indexOf(q) !== -1) &&
				(cl === '0' || c.dataset.client === cl) &&
				(filter === 'all' ||
				(filter === 'updates' && c.dataset.updates !== '0') ||
				(filter === 'plugins' && c.dataset.pluginUpdates !== '0') ||
				(filter === 'themes' && c.dataset.themeUpdates !== '0') ||
				(filter === 'core' && c.dataset.coreUpdate === '1') ||
				(filter === 'problem' && c.dataset.problem === '1') ||
				(filter === 'ssl' && c.dataset.ssl === '1') ||
				(filter === 'connector' && !!c.dataset.connector) ||
				(filter === 'vulns' && c.dataset.vulns && c.dataset.vulns !== '0'));
			c.hidden = !show;
		});
		updateSections();
		updateStats();
	}

	/* Tiles at the top: totals across all sites, recounted from the cards after every change. */
	function updateStats() {
		var box = document.getElementById('usmd-stats');
		if (!box) { return; }
		var t = { sites: 0, plugins: 0, pluginSites: 0, themes: 0, themeSites: 0, core: 0, errors: 0, conn: 0, connManual: 0, vulns: 0, vulnSites: 0 };
		var cl = clientPick ? clientPick.value : '0';
		document.querySelectorAll('.usmd-card').forEach(function (c) {
			if (cl !== '0' && c.dataset.client !== cl) { return; } // Tiles count the chosen client's sites.
			var p = parseInt(c.dataset.pluginUpdates, 10) || 0, th = parseInt(c.dataset.themeUpdates, 10) || 0;
			t.sites++;
			t.plugins += p; t.pluginSites += p ? 1 : 0;
			t.themes += th; t.themeSites += th ? 1 : 0;
			t.core += c.dataset.coreUpdate === '1' ? 1 : 0;
			t.errors += c.classList.contains('is-problem') && c.querySelector('.usmd-card-error, .usmd-pill-down') ? 1 : 0;
			t.conn += c.dataset.connector ? 1 : 0;
			t.connManual += c.dataset.connector === 'manual' ? 1 : 0;
			var vn = parseInt(c.dataset.vulns, 10) || 0;
			t.vulns += vn; t.vulnSites += vn ? 1 : 0;
		});
		var set = function (key, text) { var n = box.querySelector('[data-stat="' + key + '"]'); if (n) { n.textContent = text; } };
		var on = function (n) { return n ? 'on ' + plural(n, 'site', 'sites') : 'all up to date'; };
		set('sites', t.sites); set('plugins', t.plugins); set('themes', t.themes); set('core', t.core); set('errors', t.errors);
		set('plugin-sites', on(t.pluginSites)); set('theme-sites', on(t.themeSites));
		set('core-sites', on(t.core));
		box.querySelector('.usmd-stat-plugins').classList.toggle('has-updates', t.plugins > 0);
		box.querySelector('.usmd-stat-themes').classList.toggle('has-updates', t.themes > 0);
		box.querySelector('.usmd-stat-core').classList.toggle('has-updates', t.core > 0);
		box.querySelector('.usmd-stat-errors').classList.toggle('is-bad', t.errors > 0);
		var vt = box.querySelector('.usmd-stat-vulns');
		if (vt) {
			set('vulns', t.vulns); set('vuln-sites', on(t.vulnSites));
			vt.classList.toggle('is-bad', t.vulns > 0);
		}
		var ct = box.querySelector('.usmd-stat-connector');
		if (ct) {
			set('connector', t.conn);
			set('connector-manual', t.connManual ? t.connManual + (t.connManual === 1 ? ' needs' : ' need') + ' a manual update' : 'update like any plugin');
			ct.hidden = t.conn === 0;
			ct.classList.toggle('has-updates', t.conn > 0);
			if (!t.conn && filter === 'connector') { setFilter('all'); }
		}
	}

	/* Sections (Starred, each group or client, the rest): a section with nothing to show is hidden,
	   and each heading counts what is shown and the updates waiting in it. */
	function updateSections() {
		var starredGrid = document.getElementById('usmd-grid-starred');
		if (!starredGrid) { return; }
		var anyStarred = starredGrid.querySelector('.usmd-card') !== null;
		var filtered = filter !== 'all' || (search && search.value.trim() !== '') || (clientPick && clientPick.value !== '0');
		document.querySelectorAll('.usmd-grid-section').forEach(function (sec) {
			var cards = sec.querySelectorAll('.usmd-card');
			var shown = Array.prototype.filter.call(cards, function (c) { return !c.hidden; });
			var upd = shown.reduce(function (n, c) { return n + (parseInt(c.dataset.updates, 10) || 0); }, 0);
			var key = sec.dataset.section;
			// "All other sites" (no grouping) keeps showing even when empty, so the screen is never blank.
			sec.hidden = key === 'all' ? false : (cards.length === 0 || (filtered && shown.length === 0));
			var head = sec.querySelector('.usmd-section-head');
			if (key === 'all' && head) { head.hidden = !anyStarred; }
			var count = sec.querySelector('[data-count]');
			if (count) { count.textContent = '(' + shown.length + ')'; }
			var u = sec.querySelector('[data-section-updates]');
			if (u) { u.textContent = upd ? '(' + upd + ')' : ''; }
			var ub = sec.querySelector('[data-section-act="update"]');
			if (ub && !ub.dataset.busy) { ub.disabled = upd === 0; }
		});
	}
	if (search) { search.addEventListener('input', applyFilter); }
	/* Client picker: Refresh all / Update all then work on just that client's sites. */
	if (clientPick) {
		clientPick.addEventListener('change', function () {
			applyFilter();
			try {
				var u = new URL(window.location.href);
				if (clientPick.value === '0') { u.searchParams.delete('client'); } else { u.searchParams.set('client', clientPick.value); }
				window.history.replaceState(null, '', u.toString());
			} catch (err) { /* old browser: the filter still works */ }
		});
		if (clientPick.value !== '0') { applyFilter(); }
	}
	/* Forms that ask before submitting (data-ask). */
	document.querySelectorAll('form[data-ask]').forEach(function (f) {
		f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.ask)) { e.preventDefault(); } });
	});
	function setFilter(f) {
		filter = f;
		document.querySelectorAll('.usmd-filters .button, .usmd-stat').forEach(function (x) { x.classList.toggle('is-active', x.dataset.filter === f && f !== 'all'); });
		var allBtn = document.querySelector('.usmd-filters .button[data-filter="all"]');
		if (allBtn) { allBtn.classList.toggle('is-active', f === 'all'); }
		applyFilter();
	}
	document.querySelectorAll('.usmd-filters .button').forEach(function (b) {
		b.addEventListener('click', function () { setFilter(b.dataset.filter); });
	});
	/* ?filter=updates / problem (links from the toolbar) opens the Sites screen filtered. */
	if (document.querySelector('.usmd-grid-section')) {
		var startFilter = new URLSearchParams(window.location.search).get('filter');
		if (startFilter && document.querySelector('[data-filter="' + startFilter.replace(/[^a-z-]/g, '') + '"]')) { setFilter(startFilter); }
	}
	/* Clicking a tile shows just those sites; clicking it again shows all. */
	document.querySelectorAll('.usmd-stat').forEach(function (b) {
		b.addEventListener('click', function () { setFilter(filter === b.dataset.filter ? 'all' : b.dataset.filter); });
	});

	function visibleIds(onlyWithUpdates) {
		return Array.prototype.filter.call(document.querySelectorAll('.usmd-card'), function (c) {
			return !c.hidden && (!onlyWithUpdates || c.dataset.updates !== '0');
		}).map(function (c) { return c.dataset.id; });
	}

	var syncAll = document.getElementById('usmd-sync-all');
	if (syncAll) { syncAll.addEventListener('click', function () { queue('refresh', visibleIds(false), syncAll); }); }

	var updAll = document.getElementById('usmd-update-all');
	if (updAll) {
		updAll.addEventListener('click', function () {
			var ids = visibleIds(true);
			if (!ids.length) { log('No visible sites have updates.', 'ok'); return; }
			if (window.confirm('Install all available updates on ' + ids.length + ' site(s)?')) { queue('update', ids, updAll); }
		});
	}

	/* ---------- single-site buttons (cards and detail page) ---------- */
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.usmd-act');
		if (!btn) { return; }
		var act = btn.dataset.act, id = btn.dataset.site, reload = btn.dataset.reload === '1';

		if (act === 'remove') {
			if (!window.confirm('Remove this site from the dashboard? The connector on the site will be disconnected.')) { return; }
			btn.disabled = true;
			post('remove', { site: id }).then(function () { window.location = cfg.grid; });
			return;
		}
		if (act === 'update' && !window.confirm('Install all available updates on this site?')) { return; }
		if (act === 'thumb') {
			var panel = btn.closest('.usmd-shot-panel');
			if (panel && panel.dataset.thumbSrc) {
				if (shotBusy[panel.dataset.id]) { return; }
				btn.disabled = true; btn.textContent = 'Taking…';
				shotBusy[panel.dataset.id] = true;
				captureInBrowser(freshen(panel)).then(function () { delete shotBusy[panel.dataset.id]; btn.disabled = false; btn.textContent = 'Retake'; });
				return;
			}
			btn.disabled = true; btn.textContent = 'Taking…';
			post('thumb', { site: id }).then(function (res) {
				if (res.success && res.data.url) { window.location.reload(); return; }
				window.alert(res.data && res.data.message ? res.data.message : 'Could not take a screenshot.');
				btn.disabled = false; btn.textContent = 'Retake';
			});
			return;
		}

		if (reload && act === 'refresh') { refreshSitePage(true); return; }
		btn.disabled = true;
		var label = btn.textContent;
		btn.textContent = act === 'update' ? 'Updating…' : 'Refreshing…';
		runOne(act, id).then(function (res) {
			if (reload) {
				var bad = !res.success || (res.data.counts && res.data.counts.failed);
				reloadSitePage(bad ? { text: 'Update finished with problems: ' + summarize(res), kind: 'bad' } : { text: summarize(res) + '. Up to date as of just now.', kind: 'ok' });
				return;
			}
			if (!res.success) { log(nameOf(id) + ': ' + summarize(res), 'bad'); }
			btn.disabled = false;
			btn.textContent = label;
		});
	});

	/* ---------- site page: check for updates on open, and refresh in place ---------- */
	function siteStatus(text, kind) {
		var s = document.getElementById('usmd-site-status');
		if (!s) { return; }
		s.className = 'usmd-site-status is-' + kind;
		s.textContent = '';
		if (kind === 'busy') { var sp = el('span', 'usmd-prog-spinner'); sp.setAttribute('aria-hidden', 'true'); s.appendChild(sp); }
		s.appendChild(document.createTextNode(text));
	}

	/* Fetch this page again and swap it in, keeping the screenshot panel (it may be mid-capture). */
	function reloadSitePage(message) {
		var current = document.querySelector('.usmd-site');
		return fetch(window.location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
			var doc = new DOMParser().parseFromString(html, 'text/html');
			var fresh = doc.querySelector('.usmd-site');
			if (!fresh || !current) { window.location.reload(); return; }
			var oldShot = current.querySelector('.usmd-shot-panel'), newShot = fresh.querySelector('.usmd-shot-panel');
			if (oldShot && newShot) { newShot.replaceWith(oldShot); }
			// Keep any form being filled in (client, report email…) so typing isn't wiped.
			current.querySelectorAll('form').forEach(function (f) {
				if (f.dataset.dirty !== '1' && !f.contains(document.activeElement)) { return; }
				var act = f.querySelector('input[name="action"]');
				if (!act) { return; }
				var twin = fresh.querySelector('form input[name="action"][value="' + act.value + '"]');
				if (twin && twin.form) { twin.form.replaceWith(f); }
			});
			current.replaceWith(fresh);
			initSitePage();
			if (message) { siteStatus(message.text, message.kind); }
		}).catch(function () { window.location.reload(); });
	}

	/* Remember which site-page forms have been typed in. */
	document.addEventListener('input', function (e) {
		var f = e.target.closest && e.target.closest('.usmd-site form');
		if (f) { f.dataset.dirty = '1'; }
	});
	document.addEventListener('change', function (e) {
		var f = e.target.closest && e.target.closest('.usmd-site form');
		if (f) { f.dataset.dirty = '1'; }
	});

	var sitePageBusy = false;
	function refreshSitePage() {
		var pageEl = document.querySelector('.usmd-site');
		if (!pageEl || sitePageBusy) { return; }
		sitePageBusy = true;
		var btn = pageEl.querySelector('.usmd-act[data-act="refresh"]');
		if (btn) { btn.disabled = true; }
		siteStatus('Checking this site for updates…', 'busy');
		post('refresh', { site: pageEl.dataset.site }).then(function (res) {
			if (!res.success) {
				sitePageBusy = false;
				if (btn) { btn.disabled = false; }
				siteStatus('Could not check the site: ' + ((res.data && res.data.message) || 'unknown error'), 'bad');
				return;
			}
			var tmp = document.createElement('div'); tmp.innerHTML = (res.data.card || '').trim();
			var c = tmp.firstElementChild, n = c ? parseInt(c.dataset.updates, 10) || 0 : 0;
			return reloadSitePage({ text: (n ? updatesBreakdown(c) + ' available' : 'Up to date') + ' — checked just now.', kind: n ? 'warn' : 'ok' }).then(function () { sitePageBusy = false; });
		});
	}

	function initSitePage() {
		var pageEl = document.querySelector('.usmd-site');
		if (!pageEl) { return; }
		var selBtn = document.getElementById('usmd-update-selected');
		if (selBtn) {
			var sync = function () { selBtn.disabled = !pageEl.querySelector('.usmd-item:checked'); };
			pageEl.querySelectorAll('.usmd-item').forEach(function (b) { b.addEventListener('change', sync); });
			selBtn.addEventListener('click', function () {
				var items = Array.prototype.map.call(pageEl.querySelectorAll('.usmd-item:checked'), function (b) { return b.value; });
				selBtn.disabled = true;
				selBtn.textContent = 'Updating ' + items.length + '…';
				siteStatus('Updating ' + plural(items.length, 'item', 'items') + '…', 'busy');
				runOne('update', pageEl.dataset.site, items).then(function (res) {
					var bad = !res.success || (res.data.counts && res.data.counts.failed);
					reloadSitePage({ text: bad ? 'Finished with problems: ' + summarize(res) : summarize(res) + '.', kind: bad ? 'bad' : 'ok' });
				});
			});
		}
	}
	initSitePage();
	if (document.querySelector('.usmd-site')) { refreshSitePage(); }

	/* Site page: "Update to x.y" on one plugin, theme or WordPress (delegated: the page is swapped on reload). */
	document.addEventListener('click', function (e) {
		var btn = e.target.closest && e.target.closest('.usmd-update-one');
		if (!btn) { return; }
		var pageEl = btn.closest('.usmd-site');
		if (!pageEl || btn.disabled) { return; }
		var name = btn.dataset.name || 'this item';
		pageEl.querySelectorAll('.usmd-update-one[data-item="' + btn.dataset.item.replace(/"/g, '\\"') + '"]').forEach(function (b) {
			b.disabled = true; b.textContent = 'Updating…';
		});
		siteStatus('Updating ' + name + '…', 'busy');
		runOne('update', pageEl.dataset.site, [btn.dataset.item]).then(function (res) {
			var bad = !res.success || (res.data.counts && res.data.counts.failed);
			reloadSitePage({ text: bad ? name + ': ' + summarize(res) : name + ' updated. ' + summarize(res) + '.', kind: bad ? 'bad' : 'ok' });
		});
	});

	/* Review request: "Leave a review" opens WordPress.org in a new tab (which records it) and hides the notice;
	   the close button counts as "Maybe later". */
	var review = document.querySelector('.usmd-review');
	if (review) {
		review.addEventListener('click', function (e) {
			if (e.target.closest('[data-act="review"]')) { setTimeout(function () { review.remove(); }, 100); return; }
			if (e.target.closest('.notice-dismiss')) { fetch(review.dataset.later, { credentials: 'same-origin', redirect: 'manual' }); }
		});
	}

	/* Site page: maintenance mode on/off (delegated: the page is swapped on reload). */
	function maintenance(e) {
		var b = e.target.closest && e.target.closest('.usmd-maint-go');
		if (!b) { return; }
		e.preventDefault();
		if (sitePageBusy) { siteStatus('Still working on this site. Try again in a moment.', 'busy'); return; }
		var on = b.dataset.on === '1', form = b.closest('form'), data = { site: b.dataset.site, on: on ? 1 : 0 };
		if (on && form) {
			data.title = form.elements.title.value;
			data.message = form.elements.message.value;
			data.hours = form.elements.hours.value;
			var tpl = form.querySelector('input[name="template"]:checked');
			data.template = tpl ? tpl.value : 'maintenance';
		}
		if (on && !window.confirm('Turn on the ' + (data.template === 'coming_soon' ? 'coming soon' : 'maintenance') + ' page? Visitors will see it instead of the site until it is switched off.')) { return; }
		sitePageBusy = true;
		b.disabled = true;
		siteStatus(on ? 'Turning on maintenance mode…' : 'Turning off maintenance mode…', 'busy');
		post('maintenance', data).then(function (res) {
			var msg = res.success ? { text: res.data.message, kind: 'ok' } : { text: 'Could not change maintenance mode: ' + ((res.data && res.data.message) || 'unknown error'), kind: 'bad' };
			return reloadSitePage(msg);
		}).then(function () { sitePageBusy = false; }, function () { sitePageBusy = false; });
	}
	document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.usmd-maint-go[data-on="0"]')) { maintenance(e); } });
	/* Picking a template fills in its wording as placeholders and its usual end time. */
	document.addEventListener('change', function (e) {
		var r = e.target;
		if (!r.matches || !r.matches('.usmd-maint-form input[name="template"]')) { return; }
		var f = r.form;
		f.elements.title.placeholder = r.dataset.title;
		f.elements.message.placeholder = r.dataset.message;
		f.elements.hours.value = r.dataset.hours;
	});
	document.addEventListener('submit', function (e) {
		if (e.target.classList && e.target.classList.contains('usmd-maint-form')) {
			e.preventDefault();
			maintenance({ target: e.target.querySelector('.usmd-maint-go'), preventDefault: function () {} });
		}
	});

	/* Site page: Activate / Deactivate / Delete one plugin on this site (delegated: the page is swapped on reload). */
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.usmd-plugin-op');
		var pageEl = document.querySelector('.usmd-site');
		if (!b || !pageEl) { return; }
		if (sitePageBusy) { siteStatus('Still working on this site. Try again in a moment.', 'busy'); return; }
		var row = b.closest('.usmd-row-actions'), op = b.dataset.op, name = row.dataset.name;
		var verb = { activate: 'Activating', deactivate: 'Deactivating', delete: 'Deleting' }[op];
		if (op === 'delete' && !window.confirm('Delete ' + name + ' from this site? Its files are removed and this cannot be undone. If it is active, it is deactivated first.')) { return; }
		sitePageBusy = true;
		pageEl.querySelectorAll('.usmd-plugin-op').forEach(function (x) { x.disabled = true; });
		siteStatus(verb + ' ' + name + '…', 'busy');
		post('plugin_action', { site: pageEl.dataset.site, op: op, files: [row.dataset.file] }).then(function (res) {
			var r = res.success ? (res.data.results || [])[0] || {} : null;
			var msg, kind = 'ok';
			if (!res.success) { msg = 'Could not change ' + name + ': ' + ((res.data && res.data.message) || 'unknown error'); kind = 'bad'; }
			else if (r.result === 'failed' || r.result === 'skipped') { msg = name + ': ' + (r.error || r.result); kind = 'bad'; }
			else { msg = name + ' ' + ({ activated: 'activated', deactivated: 'deactivated', deleted: 'deleted', unchanged: 'was already like that' }[r.result] || r.result) + '.'; }
			return reloadSitePage({ text: msg, kind: kind });
		}).then(function () { sitePageBusy = false; }, function () { sitePageBusy = false; });
	});

	/* ---------- card size (remembered in this browser) ---------- */
	var grid = document.querySelector('.usmd-grid-section');
	function setSize(size) {
		if (!grid || ['s', 'm', 'l', 'list'].indexOf(size) === -1) { return; }
		document.querySelectorAll('.usmd-grid').forEach(function (g) {
			g.classList.remove('usmd-size-s', 'usmd-size-m', 'usmd-size-l', 'usmd-size-list');
			g.classList.add('usmd-size-' + size);
		});
		document.querySelectorAll('.usmd-sizes .button').forEach(function (b) { b.classList.toggle('is-active', b.dataset.size === size); });
	}
	if (grid) {
		var saved = 's';
		try { saved = window.localStorage.getItem('usmdCardSize') || 's'; } catch (e) {}
		setSize(saved);
		document.querySelectorAll('.usmd-sizes .button').forEach(function (b) {
			b.addEventListener('click', function () {
				setSize(b.dataset.size);
				try { window.localStorage.setItem('usmdCardSize', b.dataset.size); } catch (e) {}
			});
		});
	}

	/* ---------- screenshots taken by the browser (WordPress.com mShots) ----------
	 * mShots refuses many hosting servers but serves browsers, and lets other sites
	 * read its images. The browser fetches the screenshot and uploads a copy to the
	 * dashboard. While mShots is still rendering, it answers with a small
	 * "generating" image, so we wait and ask again. */
	var SHOT_TRIES = 10, SHOT_WAIT = 15000;

	function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

	function shotStatus(el, text, bad) {
		var st = el.querySelector('.usmd-thumb-status');
		if (!st) { return; }
		st.hidden = !text;
		st.textContent = text || '';
		st.classList.toggle('is-bad', !!bad);
	}

	function showImage(el, src) {
		var box = el.querySelector('.usmd-card-thumb, .usmd-shot');
		if (!box) { return; }
		var img = box.querySelector('img');
		if (!img) {
			img = document.createElement('img');
			img.alt = '';
			var empty = box.querySelector('.usmd-thumb-empty');
			if (empty) { empty.remove(); }
			box.insertBefore(img, box.firstChild);
		}
		img.src = src;
	}

	/* Resolves true if the image loads as a normal <img> within 20 seconds. */
	function preload(src) {
		return new Promise(function (resolve) {
			var img = new Image(), t = setTimeout(function () { resolve(false); }, 20000);
			img.onload = function () { clearTimeout(t); resolve(img.naturalWidth >= 600); };
			img.onerror = function () { clearTimeout(t); resolve(false); };
			img.src = src;
		});
	}

	function imageWidth(blob) {
		if (!window.createImageBitmap) { return Promise.resolve(0); }
		return createImageBitmap(blob).then(function (b) { var w = b.width; if (b.close) { b.close(); } return w; }).catch(function () { return 0; });
	}

	/* One try. Resolves {state: 'ok'|'pending'|'error'|'blocked', message, url, card} */
	function shotAttempt(el) {
		return fetch(el.dataset.thumbSrc, { mode: 'cors', cache: 'no-store', credentials: 'omit' }).then(function (res) {
			if (res.status === 403 || res.status === 401) {
				return { state: 'error', message: 'WordPress.com refused the screenshot request (HTTP ' + res.status + ').' };
			}
			if (res.status === 429 || res.status >= 500) { return { state: 'pending', message: 'busy (HTTP ' + res.status + ')' }; }
			if (!res.ok) { return { state: 'error', message: 'The screenshot service answered HTTP ' + res.status + '.' }; }
			return res.blob().then(function (blob) {
				if (res.redirected || !/^image\/(jpeg|png|webp)/.test(blob.type) || blob.size < 5000) { return { state: 'pending' }; }
				return imageWidth(blob).then(function (w) {
					if (w && w < 600) { return { state: 'pending' }; }
					var body = new FormData();
					body.append('action', 'usmd_thumb_upload');
					body.append('nonce', cfg.nonce);
					body.append('site', el.dataset.id);
					body.append('image', blob, 'screenshot.' + (blob.type.split('/')[1] || 'jpg'));
					return send(body)
						.then(function (r) { return r.json(); })
						.then(function (j) {
							if (j.success && j.data.url) { return { state: 'ok', url: j.data.url, card: j.data.card }; }
							if (j.success && j.data.pending) { return { state: 'pending' }; }
							return { state: 'error', message: (j.data && j.data.message) || 'The dashboard could not save the screenshot.' };
						})
						.catch(function () { return { state: 'error', message: 'The dashboard could not save the screenshot.' }; });
				});
			});
		}).catch(function () {
			// Network failure, or the browser wasn't allowed to read the image.
			return { state: 'blocked', message: 'Your browser could not download the screenshot (network, ad blocker or privacy setting).' };
		});
	}

	function captureInBrowser(el) {
		var n = 0;
		shotStatus(el, 'Taking screenshot…');
		function loop() {
			n++;
			return shotAttempt(el).then(function (r) {
				if (r.state === 'ok') {
					shotStatus(el, '');
					if (el.classList.contains('usmd-card') && r.card) {
						replaceCard(el.dataset.id, r.card);
					} else {
						showImage(el, r.url);
						var err = el.querySelector('.usmd-shot-error'); if (err) { err.hidden = true; }
						var meta = el.querySelector('.usmd-shot-meta .usmd-muted'); if (meta) { meta.textContent = 'Taken just now'; }
					}
					return r;
				}
				if (r.state === 'pending' && n < SHOT_TRIES) {
					shotStatus(el, 'WordPress.com is rendering… (' + n + '/' + SHOT_TRIES + ')');
					return wait(SHOT_WAIT).then(loop);
				}
				var msg = r.state === 'pending' ? 'WordPress.com did not finish the screenshot in time. It will try again next time you open the dashboard.' : r.message;
				// If the browser couldn't read the image, it may still be able to display it.
				var preview = r.state === 'blocked' ? preload(el.dataset.thumbSrc) : Promise.resolve(false);
				return preview.then(function (shown) {
					if (shown) { showImage(el, el.dataset.thumbSrc); }
					shotStatus(el, shown ? 'Preview only (not saved)' : 'Screenshot failed', true);
					var errEl = el.querySelector('.usmd-shot-error');
					if (errEl) { errEl.hidden = false; errEl.textContent = 'Last attempt failed: ' + msg; }
					var box = el.querySelector('.usmd-card-thumb'); if (box) { box.title = 'Screenshot: ' + msg; }
					post('thumb_failed', { site: el.dataset.id, message: msg });
					return r;
				});
			});
		}
		return loop();
	}

	/* ---------- Screenshot queue: two at a time, never the same site twice at once ---------- */
	var shotBusy = {}, shotQueue = [], shotWorkers = 0;

	/* Server-side capture (custom screenshot service). */
	function captureOnServer(el) {
		shotStatus(el, 'Taking screenshot…');
		return post('thumb', { site: el.dataset.id }).then(function (res) {
			if (res.success && res.data.url) {
				shotStatus(el, '');
				if (el.classList.contains('usmd-card') && res.data.card) { replaceCard(el.dataset.id, res.data.card); } else { showImage(el, res.data.url); }
				return;
			}
			if (res.success && res.data.pending) { shotStatus(el, 'Rendering… check back in a minute'); return; }
			shotStatus(el, 'Screenshot failed', true);
			var errEl = el.querySelector('.usmd-shot-error');
			if (errEl) { errEl.hidden = false; errEl.textContent = 'Last attempt failed: ' + ((res.data && res.data.message) || 'unknown error'); }
		});
	}

	/* Retake: ask the screenshot service for a new picture, not the copy it keeps of the page. */
	function freshen(el) {
		if (el && el.dataset.thumbFresh) { el.dataset.thumbSrc = el.dataset.thumbFresh.replace('FRESHMARK', Date.now().toString(36)); }
		return el;
	}

	function takeShot(el) {
		var live = el.classList.contains('usmd-card') ? (cardFor(el.dataset.id) || el) : el;
		return live.dataset.thumbSrc ? captureInBrowser(live) : captureOnServer(live);
	}

	function shotWorker() {
		var el = shotQueue.shift();
		if (!el) { shotWorkers--; updateRetakeMissing(); return Promise.resolve(); }
		var id = el.dataset.id;
		// A short pause between sites keeps us well under the screenshot service's rate limit.
		var next = function () { delete shotBusy[id]; updateRetakeMissing(); return wait(1500).then(shotWorker); };
		return takeShot(el).then(next, next);
	}

	function queueShots(els) {
		els.forEach(function (el) {
			if (!el || shotBusy[el.dataset.id]) { return; }
			shotBusy[el.dataset.id] = true;
			shotQueue.push(el);
		});
		while (shotWorkers < 2 && shotQueue.length) { shotWorkers++; shotWorker(); }
		updateRetakeMissing();
	}

	/* Cards still without a saved screenshot (never taken, failed, or preview only). */
	function missingCards() {
		return Array.prototype.filter.call(document.querySelectorAll('.usmd-card[data-has-thumb="0"]'), function (c) { return !shotBusy[c.dataset.id]; });
	}
	var retakeMissing = document.getElementById('usmd-retake-missing');
	function updateRetakeMissing() {
		if (!retakeMissing) { return; }
		var n = missingCards().length, busy = Object.keys(shotBusy).length;
		retakeMissing.disabled = !n || busy > 0;
		retakeMissing.textContent = busy ? 'Taking screenshots… (' + busy + ' left)' : 'Retake missing screenshots (' + n + ')';
	}
	if (retakeMissing) { retakeMissing.addEventListener('click', function () { queueShots(missingCards()); }); }

	/* Retake button on each card. */
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.usmd-retake');
		if (!btn) { return; }
		e.preventDefault();
		queueShots([freshen(cardFor(btn.dataset.site))]);
	});

	/* Take any due screenshots while the dashboard is open. */
	queueShots(Array.prototype.slice.call(document.querySelectorAll('[data-thumb-src][data-thumb-due="1"]')));
	updateRetakeMissing();

	/* ---------- Settings: test the screenshot service ---------- */
	var testBtn = document.getElementById('usmd-thumb-test');
	if (testBtn) {
		var out = document.getElementById('usmd-thumb-test-result');
		var say = function (text, cls) { out.textContent = text; out.className = 'usmd-test-result' + (cls ? ' ' + cls : ''); };
		testBtn.addEventListener('click', function () {
			var provider = (document.querySelector('input[name=thumb_provider]:checked') || {}).value;
			if (provider === 'off') { say('Screenshots are off.'); return; }
			testBtn.disabled = true;
			say('Testing…');
			var done = function () { testBtn.disabled = false; };
			if (provider === 'custom') {
				post('thumb_test', { template: document.getElementById('usmd-thumb-tpl').value }).then(function (res) {
					say(res.data && res.data.message ? res.data.message : 'No answer.', res.success ? 'is-ok' : 'is-bad'); done();
				});
				return;
			}
			fetch(testBtn.dataset.mshots, { mode: 'cors', cache: 'no-store', credentials: 'omit' }).then(function (res) {
				if (!res.ok) { say('WordPress.com refused the request (HTTP ' + res.status + ').', 'is-bad'); done(); return; }
				return res.blob().then(function (blob) {
					return imageWidth(blob).then(function (w) {
						if (!res.redirected && /^image\/(jpeg|png|webp)/.test(blob.type) && blob.size >= 5000 && (!w || w >= 600)) {
							say('Working. Your browser received a ' + (w ? w + 'px wide ' : '') + 'screenshot and can save it.', 'is-ok');
						} else {
							say('Reachable. WordPress.com is still rendering the test page; click Test again in a minute.', 'is-ok');
						}
						done();
					});
				});
			}).catch(function () {
				say('Your browser could not download from WordPress.com (network, ad blocker or privacy setting). Try another browser, or use another service.', 'is-bad'); done();
			});
		});
	}

	/* ---------- star / unstar (pinned to the top) ---------- */
	function placeCard(card) {
		var target = card.dataset.starred === '1' ? document.getElementById('usmd-grid-starred')
			: document.querySelector('.usmd-grid[data-grid="' + (card.dataset.section || 'all') + '"]') || document.querySelector('.usmd-grid[data-grid]');
		if (!target) { return; }
		var next = Array.prototype.find.call(target.querySelectorAll('.usmd-card'), function (c) {
			return c !== card && c.dataset.name > card.dataset.name;
		});
		target.insertBefore(card, next || null);
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.usmd-star');
		if (!btn) { return; }
		e.preventDefault();
		var id = btn.dataset.site, makeStarred = btn.getAttribute('aria-pressed') !== 'true';
		btn.setAttribute('aria-pressed', makeStarred ? 'true' : 'false');
		post('star', { site: id, starred: makeStarred ? 1 : 0 }).then(function (res) {
			if (!res.success) { btn.setAttribute('aria-pressed', makeStarred ? 'false' : 'true'); log(nameOf(id) + ': ' + summarize(res)); return; }
			var old = cardFor(id);
			if (!old) { return; }
			var t = document.createElement('div');
			t.innerHTML = res.data.card.trim();
			var fresh = t.firstElementChild;
			fresh.hidden = old.hidden;
			old.remove();
			placeCard(fresh);
			applyFilter();
		});
	});
	updateSections();

	/* ---------- groups: fold sections, act on one section, Group by, Select sites ---------- */
	function foldedState() {
		try { return JSON.parse(window.localStorage.getItem('usmdFolded') || '{}') || {}; } catch (e) { return {}; }
	}
	function setFold(sec, folded) {
		sec.classList.toggle('is-folded', folded);
		var b = sec.querySelector('.usmd-fold');
		if (b) { b.setAttribute('aria-expanded', folded ? 'false' : 'true'); }
	}
	document.querySelectorAll('.usmd-grid-section').forEach(function (sec) {
		if (foldedState()[sec.dataset.section]) { setFold(sec, true); }
	});
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.usmd-fold');
		if (!b) { return; }
		var sec = b.closest('.usmd-grid-section'), st = foldedState();
		var folded = !sec.classList.contains('is-folded');
		setFold(sec, folded);
		if (folded) { st[sec.dataset.section] = 1; } else { delete st[sec.dataset.section]; }
		try { window.localStorage.setItem('usmdFolded', JSON.stringify(st)); } catch (err) { /* private window: just not remembered */ }
	});

	/* Refresh / Update in a section heading: just the sites shown in that section (folded or not). */
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.usmd-section-act');
		if (!b) { return; }
		var sec = b.closest('.usmd-grid-section'), act = b.dataset.sectionAct;
		var title = (sec.querySelector('.usmd-fold') || sec).textContent.replace(/\s*\(\d+\)\s*$/, '').replace(/[▾★]/g, '').trim();
		var ids = Array.prototype.filter.call(sec.querySelectorAll('.usmd-card'), function (c) {
			return !c.hidden && (act !== 'update' || c.dataset.updates !== '0');
		}).map(function (c) { return c.dataset.id; });
		if (!ids.length) { log(act === 'update' ? 'Nothing to update in ' + title + '.' : 'No sites shown in ' + title + '.', 'ok'); return; }
		if (act === 'update' && !window.confirm('Install all available updates on ' + plural(ids.length, 'site', 'sites') + ' in ' + title + '?')) { return; }
		b.dataset.busy = '1';
		queue(act, ids, b).then(function () { delete b.dataset.busy; updateSections(); });
	});

	/* Group by: remembered for this user, then the screen is drawn again. */
	var groupBy = document.getElementById('usmd-group-by');
	if (groupBy) {
		groupBy.addEventListener('change', function () {
			groupBy.disabled = true;
			post('group_by', { by: groupBy.value }).then(function () { window.location.reload(); });
		});
	}

	/* Select sites: tick cards (or click them), then move them into a group. */
	var pickBar = document.getElementById('usmd-pickbar');
	if (pickBar) {
		var pickStart = document.getElementById('usmd-pick-start');
		var pickMove = document.getElementById('usmd-pick-move');
		var pickGroup = document.getElementById('usmd-pick-group');
		var pickNew = document.getElementById('usmd-pick-new');
		var picked = function () { return Array.prototype.map.call(document.querySelectorAll('.usmd-pick-box:checked'), function (b) { return b.value; }); };
		var pickSync = function () {
			var n = picked().length;
			document.getElementById('usmd-pick-count').textContent = n;
			pickMove.disabled = n === 0;
			document.querySelectorAll('.usmd-card').forEach(function (c) {
				var box = c.querySelector('.usmd-pick-box');
				c.classList.toggle('is-picked', !!(box && box.checked));
			});
		};
		var pickMode = function (on) {
			document.body.classList.toggle('usmd-picking', on);
			pickBar.hidden = !on;
			if (pickStart) { pickStart.classList.toggle('is-active', on); }
			if (!on) { document.querySelectorAll('.usmd-pick-box').forEach(function (b) { b.checked = false; }); }
			pickSync();
		};
		if (pickStart) { pickStart.addEventListener('click', function () { pickMode(!document.body.classList.contains('usmd-picking')); }); }
		document.getElementById('usmd-pick-done').addEventListener('click', function () { pickMode(false); });
		document.getElementById('usmd-pick-all').addEventListener('click', function () {
			document.querySelectorAll('.usmd-card').forEach(function (c) {
				var box = c.querySelector('.usmd-pick-box');
				var sec = c.closest('.usmd-grid-section');
				if (box && !c.hidden && !(sec && (sec.hidden || sec.classList.contains('is-folded')))) { box.checked = true; }
			});
			pickSync();
		});
		document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('usmd-pick-box')) { pickSync(); } });
		// While selecting, a click anywhere on a card ticks it instead of opening the site.
		document.addEventListener('click', function (e) {
			if (!document.body.classList.contains('usmd-picking')) { return; }
			var card = e.target.closest && e.target.closest('.usmd-card');
			if (!card || e.target.closest('.usmd-pick')) { return; }
			e.preventDefault();
			e.stopPropagation();
			var box = card.querySelector('.usmd-pick-box');
			if (box) { box.checked = !box.checked; pickSync(); }
		}, true);
		pickMove.addEventListener('click', function () {
			var ids = picked();
			if (!ids.length) { return; }
			pickMove.disabled = true;
			pickMove.textContent = 'Moving…';
			post('group_move', { sites: ids.join(','), group: pickGroup.value, new_group: pickNew.value }).then(function (res) {
				if (!res.success) {
					log((res.data && res.data.message) || 'Could not move the sites.', 'bad');
					pickMove.disabled = false; pickMove.textContent = 'Move';
					return;
				}
				window.location.reload();
			});
		});
	}

	/* Site page: Page speed "Check now" (Google takes up to a minute). */
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.usmd-speed-check');
		if (!b) { return; }
		var panel = b.closest('.usmd-speed-panel');
		b.disabled = true;
		b.textContent = 'Checking… (up to a minute)';
		post('speed_check', { site: panel.dataset.site }).then(function (res) {
			if (res.success && res.data.panel) {
				var t = document.createElement('div'); t.innerHTML = res.data.panel.trim();
				if (t.firstElementChild) { panel.replaceWith(t.firstElementChild); }
				return;
			}
			b.disabled = false; b.textContent = 'Check now';
			window.alert((res.data && res.data.message) || 'Could not check the page speed.');
		});
	});

	/* Try again: just the items that failed, on one site (progress box or the site page's Last update box). */
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.usmd-update-retry');
		if (!b || b.disabled) { return; }
		var items = [];
		try { items = JSON.parse(b.dataset.items || '[]'); } catch (err) { items = []; }
		if (!items.length) { return; }
		b.disabled = true;
		b.textContent = 'Trying again…';
		var name = nameOf(b.dataset.site);
		runOne('update', b.dataset.site, items).then(function (res) {
			if (b.dataset.inline === '1') {
				var block = b.closest('[data-site-block]');
				var ok = res && res.success && res.data;
				var fresh = updateBlock(b.dataset.site, name, ok && res.data.items ? res.data.items : [], ok ? '' : ((res && res.data && res.data.message) || 'error'), res && res.data && res.data.reason, ok && res.data.cache ? res.data.cache : []);
				if (block) { block.replaceWith(fresh); }
				return;
			}
			if (document.querySelector('.usmd-site')) { reloadSitePage({ text: summarize(res), kind: res.success && !(res.data.counts && res.data.counts.failed) ? 'ok' : 'bad' }); }
		});
	});

	/* Buttons that ask before submitting their form (data-ask). */
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('button[data-ask]');
		if (b && !window.confirm(b.dataset.ask)) { e.preventDefault(); }
	});

	/* ---------- Add Site: open the client's Add Plugins screen, searched for the connector ---------- */
	var openForm = document.getElementById('usmd-connector-open');
	if (openForm) {
		openForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var raw = document.getElementById('usmd-client-url').value.trim();
			if (!/^https?:\/\//i.test(raw)) { raw = 'https://' + raw; }
			var base;
			try { base = new URL(raw); } catch (err) { return; }
			// Their Add Plugins screen, already searched for the connector on WordPress.org.
			var url = base.origin + base.pathname.replace(/\/+$/, '') + '/wp-admin/plugin-install.php?tab=search&type=term&s=' + encodeURIComponent(openForm.dataset.slug || 'unstoppable-site-connector');
			window.open(url, '_blank', 'noopener');
		});
	}

	/* ---------- Security: lock sites to this dashboard's address, switch permissions off ---------- */
	function secReplace(id, data) {
		var tmp = document.createElement('tbody');
		var row = document.querySelector('.usmd-sec-table tr[data-site="' + id + '"]');
		if (row && data.row) { tmp.innerHTML = data.row; if (tmp.firstElementChild) { row.replaceWith(tmp.firstElementChild); } }
		var panel = document.getElementById('usmd-conn-security');
		if (panel && data.panel) { var box = document.createElement('div'); box.innerHTML = data.panel; if (box.firstElementChild) { panel.replaceWith(box.firstElementChild); } }
	}
	function secProgress(text, kind) {
		var p = document.getElementById('usmd-sec-progress');
		if (!p) { if (kind === 'bad') { window.alert(text); } return; }
		p.hidden = false; p.textContent = text; p.className = 'usmd-sec-progress' + (kind ? ' is-' + kind : '');
	}
	document.addEventListener('click', function (e) {
		var i18n = cfg.i18n || {};
		var lock = e.target.closest && e.target.closest('.usmd-sec-lock');
		var off = e.target.closest && e.target.closest('.usmd-sec-off');
		var btn = lock || off;
		if (!btn) { return; }
		e.preventDefault();
		if (!window.confirm(lock ? i18n.secLockAsk : fmt(i18n.secOffAsk, btn.dataset.label))) { return; }
		btn.disabled = true;
		var data = { site: btn.dataset.site, op: lock ? 'lock' : 'restrict' };
		if (off) { data.perm = btn.dataset.perm; }
		post('secure', data).then(function (res) {
			btn.disabled = false;
			if (res.success) { secReplace(btn.dataset.site, res.data); } else { secProgress((res.data && res.data.message) || 'Failed', 'bad'); }
		});
	});
	var lockAll = document.getElementById('usmd-sec-lock-all');
	if (lockAll) {
		lockAll.addEventListener('click', function () {
			var i18n = cfg.i18n || {};
			var rows = Array.prototype.filter.call(document.querySelectorAll('.usmd-sec-table tr[data-site]'), function (r) { return r.dataset.ready === '1' && r.dataset.locked !== '1'; });
			if (!rows.length) { secProgress(i18n.secNone, 'ok'); return; }
			if (!window.confirm(fmt(i18n.secLockAll, rows.length))) { return; }
			lockAll.disabled = true;
			var ok = 0, bad = 0, ids = rows.map(function (r) { return r.dataset.site; });
			var names = rows.map(function (r) { var a = r.querySelector('a'); return a ? a.textContent : ''; });
			(function next(i) {
				if (i >= ids.length) { lockAll.disabled = false; secProgress(fmt(i18n.secDone, ok, bad), bad ? 'bad' : 'ok'); return; }
				secProgress(fmt(i18n.secLocking, i + 1, ids.length, names[i]));
				post('secure', { site: ids[i], op: 'lock' }).then(function (res) {
					if (res.success) { ok++; secReplace(ids[i], res.data); } else {
						bad++;
						var row = document.querySelector('.usmd-sec-table tr[data-site="' + ids[i] + '"] td:nth-child(2)');
						if (row) { var n = document.createElement('div'); n.className = 'usmd-sec-bad'; n.textContent = (res.data && res.data.message) || 'Failed'; row.appendChild(n); }
					}
					next(i + 1);
				});
			})(0);
		});
	}
	document.querySelectorAll('.usmd-select-all').forEach(function (t) { t.addEventListener('focus', function () { t.select(); }); });

	/* ---------- Report: work notes ---------- */
	var workTitle = document.getElementById('usmd-work-title');
	// Editing a task: bring the form into view and put the cursor in the task name, so the change is obvious.
	var workEditing = document.querySelector('.usmd-work-form.is-editing');
	if (workEditing && workTitle) {
		// After load: the browser's jump to #usmd-work-form would otherwise take the focus back.
		var focusWork = function () {
			workEditing.scrollIntoView({ block: 'center' });
			workTitle.focus({ preventScroll: true });
			workTitle.setSelectionRange(workTitle.value.length, workTitle.value.length);
		};
		if (document.readyState === 'complete') { setTimeout(focusWork, 0); } else { window.addEventListener('load', function () { setTimeout(focusWork, 0); }); }
	}
	var workCount = document.getElementById('usmd-work-count');
	if (workTitle && workCount) {
		var countWork = function () { workCount.textContent = workTitle.value.length + ' / ' + workTitle.maxLength; };
		workTitle.addEventListener('input', countWork);
		countWork();
	}
	document.querySelectorAll('.usmd-work-delete').forEach(function (f) {
		f.addEventListener('submit', function (e) { if (!window.confirm((cfg.i18n && cfg.i18n.workDelete) || 'Delete this task?')) { e.preventDefault(); } });
	});

	/* ---------- Settings: logo picker and preview ---------- */
	var logoInput = document.getElementById('usmd-logo');
	if (logoInput) {
		var i18nL = cfg.i18n || {};
		var preview = document.getElementById('usmd-logo-preview');
		var status = document.getElementById('usmd-logo-status');
		var clearBtn = document.getElementById('usmd-logo-clear');
		var pickBtn = document.getElementById('usmd-logo-pick');
		var showStatus = function (text, kind) { status.textContent = text || ''; status.className = 'usmd-logo-status' + (kind ? ' is-' + kind : ''); };
		var check = function () {
			var url = logoInput.value.trim();
			clearBtn.hidden = !url;
			if (!url) { preview.hidden = true; preview.removeAttribute('src'); showStatus(''); return; }
			if (location.protocol === 'https:' && /^http:\/\//i.test(url)) { showStatus(i18nL.logoInsecure, 'bad'); }
			preview.onload = function () { preview.hidden = false; if (!/^http:\/\//i.test(url) || location.protocol !== 'https:') { showStatus(i18nL.logoOk, 'ok'); } };
			preview.onerror = function () { preview.hidden = true; showStatus(i18nL.logoBad, 'bad'); };
			preview.src = url;
		};
		var timer;
		logoInput.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 400); });
		logoInput.addEventListener('change', check);
		clearBtn.addEventListener('click', function () { logoInput.value = ''; check(); });
		if (logoInput.value.trim()) {
			// Check the saved logo too, so a broken one is spotted straight away.
			preview.addEventListener('error', function () { preview.hidden = true; showStatus(i18nL.logoBad, 'bad'); }, { once: true });
			if (preview.complete && preview.naturalWidth === 0 && preview.getAttribute('src')) { preview.hidden = true; showStatus(i18nL.logoBad, 'bad'); }
		}
		if (pickBtn && window.wp && wp.media) {
			var frame;
			pickBtn.addEventListener('click', function () {
				if (!frame) {
					frame = wp.media({ title: i18nL.logoTitle, button: { text: i18nL.logoButton }, library: { type: 'image' }, multiple: false });
					frame.on('select', function () {
						var att = frame.state().get('selection').first().toJSON();
						logoInput.value = att.url; check();
					});
				}
				frame.open();
			});
		}
	}

	/* ---------- Client report: a logo that can't load falls back to the agency name ---------- */
	document.querySelectorAll('.usmd-r-logo').forEach(function (img) {
		var fallback = function () {
			img.hidden = true;
			var name = img.parentNode.querySelector('.usmd-r-agency-fallback');
			if (name) { name.hidden = false; }
			var hint = document.getElementById('usmd-logo-broken');
			if (hint) {
				hint.hidden = false;
				var why = document.getElementById('usmd-logo-broken-why');
				if (why && location.protocol === 'https:' && /^http:\/\//i.test(img.getAttribute('src') || '')) {
					why.textContent = 'It starts with http:// but this dashboard uses https://, so the browser blocks it.';
				}
			}
		};
		if (img.complete && img.naturalWidth === 0) { fallback(); } else { img.addEventListener('error', fallback); }
	});

	/* ---------- Client report: print button ---------- */
	var printBtn = document.getElementById('usmd-print');
	if (printBtn) { printBtn.addEventListener('click', function () { window.print(); }); }

	/* ---------- Move dashboard ---------- */
	function lanes(list, n, fn) {
		var i = 0;
		function next() { if (i >= list.length) { return Promise.resolve(); } var item = list[i++]; return fn(item).then(next, next); }
		var runs = []; for (var k = 0; k < Math.min(n, list.length); k++) { runs.push(next()); }
		return Promise.all(runs);
	}
	var moveCodes = document.getElementById('usmd-move-codes');
	var moveRun = document.getElementById('usmd-move-run');
	if (moveCodes && moveRun) {
		moveRun.addEventListener('click', function () {
			var all = JSON.parse(moveCodes.dataset.sites || '[]'), done = JSON.parse(moveCodes.dataset.done || '[]');
			var todo = all.filter(function (id) { return done.indexOf(id) === -1; });
			var okEl = document.getElementById('usmd-move-ok'), errs = document.getElementById('usmd-move-errors');
			var ok = done.length;
			moveRun.disabled = true; errs.textContent = '';
			moveRun.textContent = 'Asking ' + todo.length + ' sites…';
			lanes(todo, 4, function (id) {
				return post('move_code', { site: id }).then(function (r) {
					if (r.success) { ok++; okEl.textContent = ok; return; }
					var li = el('li');
					li.appendChild(el('strong', '', 'Site ' + id)); li.appendChild(document.createTextNode(': ' + ((r.data && r.data.message) || 'failed')));
					errs.appendChild(li);
				});
			}).then(function () { window.location.reload(); });
		});
	}

	var moveFile = document.getElementById('usmd-move-file');
	if (moveFile) {
		var moveData = null;
		var preview = document.getElementById('usmd-move-preview'), summary = document.getElementById('usmd-move-summary');
		moveFile.addEventListener('change', function () {
			preview.hidden = true; moveData = null;
			var f = moveFile.files && moveFile.files[0]; if (!f) { return; }
			var rd = new FileReader();
			rd.onload = function () {
				try { moveData = JSON.parse(rd.result); } catch (e) { moveData = null; }
				if (!moveData || moveData.format !== 'unstoppable-site-manager-move' || !Array.isArray(moveData.sites)) {
					summary.textContent = 'That is not a move file from Unstoppable Site Manager.'; preview.hidden = false;
					document.getElementById('usmd-move-import').disabled = true; return;
				}
				var keyed = moveData.sites.filter(function (s) { return s.key; }).length;
				summary.textContent = 'From ' + (moveData.from_name || moveData.from) + ': ' + moveData.sites.length + ' sites (' + keyed + ' ready to connect), ' + (moveData.clients || []).length + ' clients.';
				document.getElementById('usmd-move-import').disabled = false;
				preview.hidden = false;
			};
			rd.readAsText(f);
		});
		document.getElementById('usmd-move-import').addEventListener('click', function () {
			if (!moveData) { return; }
			var btn = this; btn.disabled = true; moveFile.disabled = true;
			var res = document.getElementById('usmd-move-results'), prog = document.getElementById('usmd-move-progress'), list = document.getElementById('usmd-move-list');
			res.hidden = false; list.textContent = '';
			prog.textContent = 'Checking the file…';
			var head = Object.assign({}, moveData); delete head.sites;
			post('move_import_start', { head: JSON.stringify(head), settings: document.getElementById('usmd-move-settings').checked ? 1 : 0 }).then(function (r) {
				if (!r.success) { prog.textContent = (r.data && r.data.message) || 'The file could not be imported.'; btn.disabled = false; moveFile.disabled = false; return; }
				var map = JSON.stringify(r.data.clients || {}), n = 0, ok = 0, locked = 0, bad = 0, total = moveData.sites.length;
				return lanes(moveData.sites, 2, function (site) {
					return post('move_import_site', { site: JSON.stringify(site), clients: map }).then(function (x) {
						n++;
						var li = el('li', x.success ? (x.data.locked ? 'is-warn' : 'is-ok') : 'is-bad');
						li.appendChild(el('strong', '', site.name || site.url));
						if (x.success && !x.data.locked) { ok++; li.appendChild(document.createTextNode(x.data.already ? ': already moved here' : ': connected')); }
						else if (x.success) { locked++; li.appendChild(document.createTextNode(': connected, but locked to the old dashboard\'s IP address. Allow this dashboard\'s address on the site (Tools > Unstoppable Site Connector > Security).')); }
						else { bad++; li.appendChild(document.createTextNode(': ' + ((x.data && x.data.message) || 'failed') + (x.data && x.data.kept ? ' Its history is here; reconnect it with a connection key from the site.' : ''))); }
						list.appendChild(li);
						prog.textContent = 'Imported ' + n + ' of ' + total + '…';
					});
				}).then(function () {
					prog.textContent = 'Done: ' + ok + ' connected' + (locked ? ', ' + locked + ' need their IP lock updated' : '') + (bad ? ', ' + bad + ' need reconnecting by hand' : '') + '.';
					var a = el('a', 'button button-primary', 'Go to Sites'); a.href = cfg.grid; prog.appendChild(document.createTextNode(' ')); prog.appendChild(a);
				});
			});
		});
	}
})();
