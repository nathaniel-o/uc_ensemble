(function () {
	'use strict';

	if (typeof ucMigrate === 'undefined') {
		return;
	}

	function postForm(action, extra) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', ucMigrate.nonce);
		if (extra) {
			Object.keys(extra).forEach(function (key) {
				body.append(key, extra[key]);
			});
		}
		return fetch(ucMigrate.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		}).then(function (res) {
			return res.json().then(function (data) {
				if (!res.ok || !data || !data.success) {
					var msg =
						(data && data.data && data.data.message) ||
						ucMigrate.i18n.error;
					throw new Error(msg);
				}
				return data.data;
			});
		});
	}

	/* -------- Export (stepped) -------- */
	(function initExport() {
		var form = document.getElementById('uc-migrate-export-form');
		if (!form) {
			return;
		}

		var submitBtn = document.getElementById('uc-migrate-export-submit');
		var cancelBtn = document.getElementById('uc-migrate-export-cancel');
		var progress = document.getElementById('uc-migrate-export-progress');
		var bar = document.getElementById('uc-migrate-export-bar');
		var status = document.getElementById('uc-migrate-export-status');
		var excludeAio = document.getElementById('uc-migrate-exclude-aio');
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
			return postForm('uc_migrate_export_step', {}).then(function (data) {
				setProgress(data.percent || 0, data.message || '');
				if (data.done) {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(100, data.message || ucMigrate.i18n.exportDone);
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
			setProgress(1, ucMigrate.i18n.exportStart);

			postForm('uc_migrate_export_start', {
				exclude_aio: excludeAio && excludeAio.checked ? '1' : '',
			})
				.then(function (data) {
					if (data.job && data.job.message) {
						setProgress(data.job.percent || 1, data.job.message);
					}
					return stepLoop();
				})
				.catch(function (err) {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(0, err.message || ucMigrate.i18n.error);
				});
		});

		cancelBtn.addEventListener('click', function () {
			cancelled = true;
			postForm('uc_migrate_export_cancel', {})
				.catch(function () {
					/* ignore */
				})
				.finally(function () {
					submitBtn.disabled = false;
					cancelBtn.hidden = true;
					setProgress(0, ucMigrate.i18n.exportCancelled);
				});
		});
	})();

	/* -------- Chunked import upload -------- */
	(function initChunkUpload() {
		var form = document.getElementById('uc-migrate-chunk-form');
		if (!form) {
			return;
		}

		var fileInput = document.getElementById('uc-migrate-file');
		var progress = document.getElementById('uc-migrate-chunk-progress');
		var bar = document.getElementById('uc-migrate-chunk-bar');
		var status = document.getElementById('uc-migrate-chunk-status');
		var submitBtn = document.getElementById('uc-migrate-chunk-submit');
		var chunkSize = parseInt(ucMigrate.chunkSize, 10);
		if (!chunkSize || chunkSize < 1) {
			chunkSize = 4 * 1024 * 1024;
		}

		function uuid() {
			if (window.crypto && crypto.randomUUID) {
				return crypto.randomUUID();
			}
			return 'ucm-' + Date.now() + '-' + Math.random().toString(16).slice(2);
		}

		function setProgress(pct, message) {
			progress.hidden = false;
			bar.style.width = Math.max(0, Math.min(100, pct)) + '%';
			status.textContent = message || '';
		}

		function uploadChunk(file, uploadId, index, total) {
<<<<<<< Updated upstream
			var start = index * chunkSize;
			var end = Math.min(file.size, start + chunkSize);
=======
			var start = index * ucMigrate.chunkSize;
			var end = Math.min(file.size, start + ucMigrate.chunkSize);
>>>>>>> Stashed changes
			var blob = file.slice(start, end);
			var body = new FormData();
			body.append('action', 'uc_migrate_chunk_upload');
			body.append('nonce', ucMigrate.chunkNonce);
			body.append('upload_id', uploadId);
			body.append('chunk_index', String(index));
			body.append('chunk_total', String(total));
			body.append('filename', file.name);
			body.append('chunk', blob, file.name + '.part' + index);

			return fetch(ucMigrate.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body,
			}).then(function (res) {
<<<<<<< Updated upstream
				return res.text().then(function (text) {
					var data = null;
					try {
						data = JSON.parse(text);
					} catch (e) {
						if (res.status === 413) {
							throw new Error('The server rejected the upload because it was larger than the PHP post limit.');
						}
						throw new Error(ucMigrate.i18n.error + ' (HTTP ' + res.status + ')');
					}
=======
				return res.json().then(function (data) {
>>>>>>> Stashed changes
					if (!res.ok || !data || !data.success) {
						var msg =
							(data && data.data && data.data.message) ||
							ucMigrate.i18n.error;
						throw new Error(msg);
					}
					return data.data;
				});
			});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			var file = fileInput.files && fileInput.files[0];
			if (!file) {
				alert('Choose a .zip file first.');
				return;
			}

<<<<<<< Updated upstream
			var total = Math.max(1, Math.ceil(file.size / chunkSize));
=======
			var total = Math.max(1, Math.ceil(file.size / ucMigrate.chunkSize));
>>>>>>> Stashed changes
			var uploadId = uuid();
			var index = 0;

			submitBtn.disabled = true;
			setProgress(0, ucMigrate.i18n.uploading);

			function next() {
				return uploadChunk(file, uploadId, index, total).then(function (data) {
					index += 1;
					var pct = Math.round((index / total) * 100);
					setProgress(pct, 'Uploaded chunk ' + index + ' / ' + total);

					if (!data.done) {
						return next();
					}

					setProgress(100, ucMigrate.i18n.done);

					var oldEl = document.getElementById('uc-migrate-old-urls-chunk');
					var newEl = document.getElementById('uc-migrate-new-url-chunk');
					var swapEl = document.getElementById('uc-migrate-swap-files-chunk');
					document.getElementById('uc-migrate-uploaded-file').value = data.filename;
					document.getElementById('uc-migrate-uploaded-old').value = oldEl.value;
					document.getElementById('uc-migrate-uploaded-new').value = newEl.value;
					document.getElementById('uc-migrate-uploaded-swap').value = swapEl.checked
						? '1'
						: '';

					document.getElementById('uc-migrate-import-uploaded-form').submit();
				});
			}

			next().catch(function (err) {
				submitBtn.disabled = false;
				setProgress(0, err.message || ucMigrate.i18n.error);
			});
		});
	})();
})();
