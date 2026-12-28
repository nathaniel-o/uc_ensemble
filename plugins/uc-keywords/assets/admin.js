(function () {
	'use strict';

	if (typeof ucKeywords === 'undefined') {
		return;
	}

	function postForm(action, extra, timeoutMs) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', ucKeywords.nonce);
		if (extra) {
			Object.keys(extra).forEach(function (key) {
				body.append(key, extra[key]);
			});
		}
		var controller = new AbortController();
		var timer = window.setTimeout(function () {
			controller.abort();
		}, timeoutMs || 40000);
		return fetch(ucKeywords.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
			signal: controller.signal,
		})
			.then(function (res) {
				return res.text().then(function (text) {
					var data = null;
					try {
						data = text ? JSON.parse(text) : null;
					} catch (e) {
						data = null;
					}
					if (!res.ok || !data || !data.success) {
						var msg =
							(data && data.data && data.data.message) ||
							ucKeywords.i18n.error;
						throw new Error(msg);
					}
					return data.data;
				});
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') {
					throw new Error(ucKeywords.i18n.timeout);
				}
				throw err;
			})
			.finally(function () {
				window.clearTimeout(timer);
			});
	}

	(function initMarkdown() {
		var src = document.getElementById('uc-keywords-md-src');
		var out = document.getElementById('uc-keywords-md-out');
		if (!src || !out || typeof marked === 'undefined') {
			return;
		}
		out.innerHTML = marked.parse(src.value);
	})();

	(function initRunPick() {
		document.querySelectorAll('.uc-keywords-run-pick-form').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				var boxes = form.querySelectorAll('input[type="checkbox"][name="run_files[]"]');
				var n = 0;
				boxes.forEach(function (box) {
					if (box.checked) {
						n += 1;
					}
				});
				var min = parseInt(form.getAttribute('data-min') || '1', 10);
				var max = parseInt(form.getAttribute('data-max') || '0', 10);
				if (n < min || (max > 0 && n > max)) {
					event.preventDefault();
				}
			});
		});
	})();

	(function initRun() {
		var form = document.getElementById('uc-keywords-run-form');
		if (!form) {
			return;
		}

		var submitBtn = document.getElementById('uc-keywords-run-submit');
		var cancelBtn = document.getElementById('uc-keywords-run-cancel');
		var progress = document.getElementById('uc-keywords-run-progress');
		var bar = document.getElementById('uc-keywords-run-bar');
		var status = document.getElementById('uc-keywords-run-status');
		var cancelled = false;

		function setProgress(pct, message) {
			progress.hidden = false;
			bar.style.width = Math.max(0, Math.min(100, pct || 0)) + '%';
			status.textContent = message || '';
		}

		function stepLoop() {
			if (cancelled) {
				return Promise.resolve();
			}
			return postForm('uc_keywords_run_step', {}).then(function (data) {
				setProgress(data.percent || 0, data.message || '');
				if (data.done) {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(100, data.message || ucKeywords.i18n.done);
					window.setTimeout(function () {
						window.location.reload();
					}, 800);
					return;
				}
				return stepLoop();
			});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			cancelled = false;
			submitBtn.disabled = true;
			cancelBtn.hidden = false;
			setProgress(1, ucKeywords.i18n.start);

			var payload = {
				source: (document.getElementById('uc-keywords-source') || {}).value || '',
				site: document.getElementById('uc-keywords-site').checked ? '1' : '',
				max_pages: (document.getElementById('uc-keywords-max-pages') || {}).value || '50',
				top: (document.getElementById('uc-keywords-top') || {}).value || '100',
				ngram_max: (document.getElementById('uc-keywords-ngram') || {}).value || '3',
				keep_stops: document.getElementById('uc-keywords-keep-stops').checked
					? '1'
					: '',
				paste_text: (document.getElementById('uc-keywords-paste') || {}).value || '',
			};

			postForm('uc_keywords_run_start', payload)
				.then(function (data) {
					setProgress(data.percent || 5, data.message || '');
					return stepLoop();
				})
				.catch(function (err) {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(0, err.message || ucKeywords.i18n.error);
				});
		});

		cancelBtn.addEventListener('click', function () {
			cancelled = true;
			postForm('uc_keywords_run_cancel', {})
				.then(function () {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(0, ucKeywords.i18n.cancel);
				})
				.catch(function () {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
				});
		});
	})();

	(function initSpellcheck() {
		var form = document.getElementById('uc-keywords-spell-form');
		if (!form) {
			return;
		}

		var submitBtn = document.getElementById('uc-keywords-spell-submit');
		var cancelBtn = document.getElementById('uc-keywords-spell-cancel');
		var progress = document.getElementById('uc-keywords-spell-progress');
		var bar = document.getElementById('uc-keywords-spell-bar');
		var status = document.getElementById('uc-keywords-spell-status');
		var cancelled = false;

		function setProgress(pct, message) {
			progress.hidden = false;
			bar.style.width = Math.max(0, Math.min(100, pct || 0)) + '%';
			status.textContent = message || '';
		}

		function stepLoop() {
			if (cancelled) {
				return Promise.resolve();
			}
			return postForm('uc_keywords_spell_step', {}).then(function (data) {
				setProgress(data.percent || 0, data.message || '');
				if (data.done) {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(100, data.message || ucKeywords.i18n.spellDone);
					window.setTimeout(function () {
						window.location.reload();
					}, 800);
					return;
				}
				return stepLoop();
			});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			cancelled = false;
			submitBtn.disabled = true;
			cancelBtn.hidden = false;
			setProgress(1, ucKeywords.i18n.spellStart);

			postForm('uc_keywords_spell_start', {
				ignore: (document.getElementById('uc-keywords-spell-ignore') || {}).value || '',
			})
				.then(function (data) {
					setProgress(data.percent || 5, data.message || '');
					return stepLoop();
				})
				.catch(function (err) {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(0, err.message || ucKeywords.i18n.error);
				});
		});

		cancelBtn.addEventListener('click', function () {
			cancelled = true;
			postForm('uc_keywords_spell_cancel', {})
				.then(function () {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(0, ucKeywords.i18n.spellCancel);
				})
				.catch(function () {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
				});
		});
	})();

	(function initVolume() {
		var form = document.getElementById('uc-keywords-volume-form');
		if (!form) {
			return;
		}

		var submitBtn = document.getElementById('uc-keywords-volume-submit');
		var status = document.getElementById('uc-keywords-volume-status');
		var results = document.getElementById('uc-keywords-volume-results');

		function formatNumber(value) {
			if (value === null || typeof value === 'undefined' || value === '') {
				return '—';
			}
			return Number(value).toLocaleString();
		}

		function formatCpc(value) {
			if (value === null || typeof value === 'undefined' || Number(value) <= 0) {
				return '—';
			}
			return '$' + Number(value).toLocaleString(undefined, {
				minimumFractionDigits: 2,
				maximumFractionDigits: 2,
			});
		}

		function renderResults(data) {
			if (!results) {
				return;
			}
			var rows = (data && data.rows) || [];
			var label = (data && data.period && data.period.label) || '';
			var html = '<h2>Last estimate</h2>';
			if (!rows.length) {
				html += '<p>No volume lookup has been run yet.</p>';
				results.innerHTML = html;
				return;
			}
			html += '<p>United States estimates for ' + label + '.</p>';
			html += '<table class="widefat striped uc-keywords-volume-table"><thead><tr>';
			html += '<th>Term</th><th>Approx. last month</th><th>12-month average</th><th>CPC</th><th>Notes</th>';
			html += '</tr></thead><tbody>';
			rows.forEach(function (row) {
				html += '<tr>';
				html += '<td><strong></strong></td>';
				html += '<td>' + formatNumber(row.prior_volume) + '</td>';
				html += '<td>' + (row.avg_volume ? formatNumber(row.avg_volume) : '—') + '</td>';
				html += '<td>' + formatCpc(row.cpc) + '</td>';
				html += '<td></td>';
				html += '</tr>';
			});
			html += '</tbody></table>';
			html += '<p class="description">These figures are estimates. Google rounds Keyword Planner volumes into bands, and Trends only reports relative interest.</p>';
			results.innerHTML = html;
			var bodyRows = results.querySelectorAll('tbody tr');
			rows.forEach(function (row, index) {
				if (!bodyRows[index]) {
					return;
				}
				bodyRows[index].querySelector('strong').textContent = row.term || '';
				bodyRows[index].children[4].textContent = row.note || '';
			});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			submitBtn.disabled = true;
			status.hidden = false;
			status.textContent = ucKeywords.i18n.volumeStart;

			postForm(
				'uc_keywords_volume',
				{
					terms: (document.getElementById('uc-keywords-volume-terms') || {}).value || '',
				},
				90000
			)
				.then(function (data) {
					submitBtn.disabled = false;
					status.textContent = ucKeywords.i18n.volumeDone;
					renderResults(data);
				})
				.catch(function (err) {
					submitBtn.disabled = false;
					status.textContent = err.message || ucKeywords.i18n.error;
				});
		});
	})();
})();
