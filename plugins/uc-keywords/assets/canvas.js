import { JSONCanvasViewer, parser } from './json-canvas-viewer.js';

const dataEl = document.getElementById('uc-canvas-data');
const board = document.getElementById('uc-canvas-board');

if (dataEl && board && dataEl.textContent) {
	const canvas = JSON.parse(dataEl.textContent);
	new JSONCanvasViewer({
		container: board,
		canvas,
		parser,
	});
}
