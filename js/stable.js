/*
 *
 *	Copyright Emil A Eklund - Column List Widget 1.03
 *			 (http://webfx.eae.net/dhtml/collist/columnlist.html)
 *	Copyright Erik Arvidsson - Sortable Table 1.12
 *			 (http://webfx.eae.net/dhtml/sortabletable/sortabletable.html)
 *	Copyright 2007, 2008 Carsten Niebuhr
 *			 (http://trac.utorrent.com/trac)
 *	Copyright 2009, 2011 Novik
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *   http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
*/

var TYPE_STRING = 0;
var TYPE_STRING_LABEL = 1;
var TYPE_STRING_NO_CASE = 2;
var TYPE_NUMBER = 3;
var TYPE_DATE = 4;
var TYPE_PROGRESS = 5;
var TYPE_PEERS = 6;
var TYPE_SEEDS = 7;
var ALIGN_AUTO = 0;
var ALIGN_LEFT = 1;
var ALIGN_CENTER = 2;
var ALIGN_RIGHT = 3;

var dxSTable = function()
{
	this.rowdata = {};
	this.rowIDs = [];
	this.rowSel = {};
	this.maxRows = false;
	this.noDelayingDraw = true;
	this.viewRows = 0;
	this.colsdata = new Array();
	this.stSel = [];
	this.format = function(r) { return r; };
	this.sortId = '';
	this.reverse = 0;
	this.sortId2 = '';
	this.secRev = 0;
	this.colDnD = null;
	this.colOrder = new Array();
	this.ids = new Array();
	this.onselect = null;
	this.ondelete = null;
	this.onsort = null;
	this.onmove = null;
	this.onresize = null;
	this.ondblclick = null;
	this.currIndex = -1;
	this.hotCell = -1;
	this.index = -1;
	this.indexNew = -1;
	this.isMoving = false;
	this.isResizing = false;
	this.isSorting = false;
	this.mouseX = 0;  // x offset of cursor relative to the cell's left border
	this.selCount = 0;
	this.created = false;
	this.prgStartColor = new RGBackground(".meter-value-start-color");
	this.prgEndColor = new RGBackground(".meter-value-end-color");
	this.mni = 0;
	this.mxi = 0;
	this.pendingSync = {};
	this._rowCount = 0;
	this._trHeight = 0;
	this._tpadHeight = -1;
	this._bpadHeight = -1;
	this._colClassPrefix = '';
	this._colAligns = [];
	this._idToCol = null;
	this._colToOrder = null;
	this._dBody = null;
	this._tHeadRow = null;
	this._tHeadCols = null;
	this._tpad = null;
	this._tpadEl = null;
	this._tBody = null;
	this._tBodyEl = null;
	this._tBodyCols = null;
	this._bpad = null;
	this._bpadEl = null;
	this._scp = null;
	this._colReszObj = null;
	this._rowCover = null;
	this._obj = null;
	this._sepobj = null;
	this.syncDOMHandlers = {
		throttle: {
			timeoutId: 0,
			delayMs: 500
		},
		debounce: {
			timeoutId: 0,
			startTime: -1,
			delayMs: 50
		},
		lazy: false,
		reqAFrameId: 0
	};
}

dxSTable.prototype.setPaletteByURL = function(url) {
	// TODO: deprecated, remove in v6
	noty("`dxSTable.setPaletteByURL()` is deprecated and will be removed in v6. Please avoid using this method.");
}

dxSTable.prototype.bindKeys = function()
{
	$(document).off("keydown", this.keyEvents);
	$(document).on("keydown", this, this.keyEvents);
}

dxSTable.prototype._rebuildColMaps = function()
{
	const idToCol = Object.create(null);
	for (let i = 0; i < this.ids.length; i++)
		idToCol[this.ids[i]] = i;
	this._idToCol = idToCol;

	const colToOrder = Object.create(null);
	for (let i = 0; i < this.colOrder.length; i++)
		colToOrder[this.colOrder[i]] = i;
	this._colToOrder = colToOrder;
}

dxSTable.prototype.create = function(ele, styles, aName)
{
	if(!ele || this.created)
		return;
	this.prefix = aName;
	const cgEl = document.createElement("colgroup");
	const theadRowEl = document.createElement("tr");
	const theadEl = document.createElement("thead");
	theadEl.appendChild(theadRowEl);
	const tpadRowEl = document.createElement("tr");
	const tpadTbody = document.createElement("tbody");
	tpadTbody.className = "stable-virtpad";
	tpadTbody.appendChild(tpadRowEl);
	const tbodyEl = document.createElement("tbody");
	const bpadRowEl = document.createElement("tr");
	const bpadTbody = document.createElement("tbody");
	bpadTbody.className = "stable-virtpad";
	bpadTbody.appendChild(bpadRowEl);
	const tableEl = document.createElement("table");
	tableEl.append(cgEl, theadEl, tpadTbody, tbodyEl, bpadTbody);
	const dBodyEl = document.createElement("div");
	dBodyEl.className = "stable-body";
	dBodyEl.appendChild(tableEl);

	const rowCoverEl = document.createElement("div");
	rowCoverEl.className = "rowcover";
	rowCoverEl.style.display = "none";
	const objEl = document.createElement("div");
	objEl.className = "stable-move-header";
	objEl.style.display = "none";
	const sepobjEl = document.createElement("div");
	sepobjEl.className = "stable-separator-header";
	sepobjEl.style.display = "none";
	const colReszObjEl = document.createElement("div");
	colReszObjEl.className = "stable-resize-header";
	colReszObjEl.style.display = "none";
	const scpEl = document.createElement("span");
	scpEl.className = "stable-scrollpos";
	const gadgetsEl = document.createElement("div");
	gadgetsEl.className = "stable-gadgets";
	gadgetsEl.append(rowCoverEl, objEl, sepobjEl, colReszObjEl, scpEl);

	this.dCont = $(ele).addClass("stable");
	ele.append(dBodyEl, gadgetsEl);

	this._dBody = dBodyEl;
	this._tHeadRow = $(theadRowEl);
	this._tHeadCols = theadRowEl.getElementsByTagName("td");
	this._tpadEl = tpadRowEl;
	this._tpad = $(tpadRowEl);
	this._tBodyEl = tbodyEl;
	this._tBody = $(tbodyEl);
	this._tBodyCols = cgEl.getElementsByTagName("col");
	this._bpadEl = bpadRowEl;
	this._bpad = $(bpadRowEl);
	this._scp = scpEl;
	this._colReszObj = $(colReszObjEl);
	this._rowCover = $(rowCoverEl);
	this._obj = $(objEl);
	this._sepobj = $(sepobjEl);
	this._colClassPrefix = `stable-${ele.id || this.dCont.attr("id")}-col-`;

	for (let i in this.colOrder) {
		if (this.colOrder[i] >= styles.length) {
			this.colOrder = new Array();
			break;
		}
	}
	this.colDnD = new DnD(
		theadRowEl,
		{
			allowMobile: true,
			onStart: (ev) => {
				if (ev && ev.which === 3) {
					this.onRightClick(ev);
					return;
				}

				if (this.hotCell > -1) {
					this.isResizing = true;
					this.isMoving = false;
				} else {
					this.isSorting = true;
					this.index = this.currIndex;
					const p = this.tHeadCols[this.index];
					this.obj.css({
						width: p.offsetWidth - 16,
						left: p.offsetLeft - this.dBody.scrollLeft,
						"text-align": (this.colsdata[this.index].type == TYPE_NUMBER) ? "right" : "left",
						cursor: "move",
					}).text(p.lastChild.innerText);
				}
				return true;
			},
			onRun: (ev) => {
				if (this.isResizing) {
					this.colDragResize(ev);
				} else {
					if (ev.originalEvent.movementX === 0 && ev.originalEvent.movementY === 0) return;
					this.isMoving = true;
					this.isSorting = false;
					this.colDragMove(ev);
				}
			},
			onFinish: (ev) => {
				if (this.isResizing) {
					this.colDragResizeEnd(ev);
				} else if (this.isMoving) {
					this.colDragMoveEnd(ev);
				} else {
					this.Sort(ev);
				}
				this.isResizing = false;
				this.isMoving = false;
				this.isSorting = false;
			},
		},
	);
	const headFrag = document.createDocumentFragment();
	const cgFrag = document.createDocumentFragment();
	const tdEls = [];
	for (let i = 0; i < styles.length; i++) {
		if(!$type(this.colOrder[i]))
			this.colOrder[i] = i;
		if(!$type(styles[this.colOrder[i]].enabled))
			styles[this.colOrder[i]].enabled = true;
		this.colsdata[i] = styles[this.colOrder[i]];
		this.colsdata[i].width = iv(this.colsdata[i].width);
		this.ids[i] = styles[i].id;

		const tdEl = document.createElement("td");
		const divEl = document.createElement("div");
		const spanEl = document.createElement("span");
		spanEl.textContent = this.colsdata[i].text;
		divEl.appendChild(spanEl);
		tdEl.appendChild(divEl);
		tdEl.style.width = this.colsdata[i].width + "px";
		tdEl.setAttribute("index", i);
		if (!this.colsdata[i].enabled)
			tdEl.style.display = "none";
		headFrag.appendChild(tdEl);
		tdEls.push(tdEl);

		const colEl = document.createElement("col");
		colEl.style.width = this.colsdata[i].width + "px";
		if (!this.colsdata[i].enabled)
			colEl.style.display = "none";
		cgFrag.appendChild(colEl);
	}
	theadRowEl.appendChild(headFrag);
	cgEl.appendChild(cgFrag);
	this._rebuildColMaps();

	for (let i = 0; i < tdEls.length; i++) {
		const td = $(tdEls[i]);
		td.mouseclick((e) => {
			this.onRightClick(e);
		});
		if(!$.support.touchPrimary)
			td.on('mousedown', (e) => { this.bindKeys(); });
	}

	this.tBody.mouseclick(this.handleClick.bind(this));
	if(typeof this.ondblclick === 'function') {
		this.tBody.dblclick(this.handleClick.bind(this));
	}

	// Fast monomorphic extractor when ids match the default 17 torrent columns
	this._isStdTrtCols = (aName === "trt" && styles.length === 17 &&
		this.ids[0] === "name" && this.ids[1] === "status" && this.ids[2] === "size" &&
		this.ids[3] === "done" && this.ids[4] === "downloaded" && this.ids[5] === "uploaded" &&
		this.ids[6] === "ratio" && this.ids[7] === "dl" && this.ids[8] === "ul" &&
		this.ids[9] === "eta" && this.ids[10] === "label" && this.ids[11] === "peers" &&
		this.ids[12] === "seeds" && this.ids[13] === "priority" && this.ids[14] === "created" &&
		this.ids[15] === "remaining" && this.ids[16] === "save_path");

	this.init();
	this.resizeColumn();
	this.created = true;
}

dxSTable.prototype.handleClick = function(e)
{
	const row = $(e.target).parents('tr')[0];
	// clearRows() drops the data at once but leaves the old rows in the DOM
	// until the deferred sync removes them. An event landing on one of them --
	// on a touch device, the browser's own mousedown that follows the dblclick
	// which just changed the listing -- must not reach the handlers with an id
	// the table no longer holds.
	if (!row || !(row.id in this.rowdata))
		return;
	if (e.type == 'dblclick') {
		this.ondblclick(row);
	} else if (e.which === 3 || e.which === 1) {
		// only select rows with left or right click
		this.selectRow(e, row);
	}
}

dxSTable.prototype.toggleColumn = function(i) {
	this.colsdata[i].enabled = !this.colsdata[i].enabled;
	this._colsSized = false;
	$(this.tBodyCols[i]).toggle(this.colsdata[i].enabled);
	$(this.tHeadCols[i]).toggle(this.colsdata[i].enabled);
	this.tBody.find(`tr td:nth-child(${i + 1})`).toggle(this.colsdata[i].enabled);
	if(this.colsdata[i].enabled)
	{
		$(this.tBodyCols[i]).width( this.colsdata[i].width );
		$(this.tHeadCols[i]).width( this.colsdata[i].width );
	}
	this.resizeColumn();
	if($type(this.onresize) == "function")
		this.onresize();
}

dxSTable.prototype.removeColumnById = function(id, name)
{
	this.removeColumn(this.getColById(id), name);
}

dxSTable.prototype.removeColumn = function(no) {
	const i = this.getColOrder(no);
	if(i>=0)
	{
		$(this.tHeadCols[i]).remove();
		$(this.tBodyCols[i]).remove();

		for (var D = 0, B = this.tBody[0].childNodes.length; D < B; D ++ )
			$(this.tBody[0].childNodes[D].childNodes[i]).remove();

		this.ids.splice(no,1);
		this.colOrder.splice(i,1);
		for(var j = 0; j < this.cols; j++)
			if(this.colOrder[j] > no)
				this.colOrder[j]--;

		this.colsdata.splice(i,1);
		this._isStdTrtCols = false;
		this._rebuildColMaps();

		for(let c = i; c < this.cols; c++)
			this.tHeadCols[c].setAttribute("index", c);
		if(this.getColNoById(this.sortId) === i)
			this.sortId = '';
		if(this.getColNoById(this.sortId2) === i) {
			this.sortId2 = '';
			this.secRev = 0;
		}

		this.resizeColumn();
	}
}

dxSTable.prototype.onRightClick = function(e)
{
        if((e.which==3) && !this.isMoving)
        {
		theContextMenu.clear();
		for(let i = 0; i<this.colsdata.length; i++)
		{
			if(this.colOrder[i])
			{
				var a = [this.colsdata[i].text, () => theWebUI.getTable(this.prefix).toggleColumn(i)];
				if(this.colsdata[i].enabled)
					a.unshift(CMENU_SEL);
				theContextMenu.add(a);
			}
		}
		theContextMenu.setNoHide();
		theContextMenu.show(e.clientX,e.clientY);
		return(false);
	}
}

dxSTable.prototype.calcSize = function() {
	// TODO: remove in v6
	noty("`dxStable.calcSize()` is deprecated and will be removed in v6. Please avoid using it and run `dxSTable.resizeColumn()` directly.")
}

dxSTable.prototype.resizeColumn = function() {
	const tbody = this._tBodyEl || this.tBody[0];
	if (!tbody)
		return;

	var _e = this.tBodyCols;
	const needsCellWidth = (browser.isSafari || browser.isKonqueror) && tbody.rows.length > 0;
	if (this._colsSized && !needsCellWidth)
		return;
	const firstRowCells = needsCellWidth ? tbody.rows[0].cells : null;
	for (var i = 0, len = _e.length; i < len; i++) {
		const w = this.colsdata[i].width;
		const wPx = w + "px";
		if (_e[i].style.width !== wPx) {
			_e[i].style.width = wPx;
		}
		if (firstRowCells && firstRowCells[i]) {
			if ((firstRowCells[i].width || browser.isSafari) && (firstRowCells[i].width != w) && (w >= 4)) {
				firstRowCells[i].width = w;
			}
		}
	}
	this._colsSized = true;
}

/**
 * Moves a column identified by the given index number, to a location
 * by the given target index number.
 *
 * @param {Number} _11 Origin index of the moving column.
 * @param {Number} _12 New index of the moving column.
 * @returns
 */
dxSTable.prototype.moveColumn = function(_11, _12) {
	if(_11 == _12)
		return;

	// move header cells
	const oHeadCol = this.tHeadCols[_11];
	if(_12 == this.cols) {
		this.tHeadRow[0].appendChild(oHeadCol);
	} else {
		$(this.tHeadCols[_12]).before(oHeadCol);
	}

	// move body colgroup cols
	const oBodyCol = this.tBodyCols[_11];
	const oBodyParent = oBodyCol.parentNode;
	if(_12 == this.cols) {
		oBodyParent.appendChild(oBodyCol);
	} else {
		$(this.tBodyCols[_12]).before(oBodyCol);
	}

	// move body cells row by row
	const aRows = this.tBody[0].rows;
	for(let i = 0; i < aRows.length; i++) {
		const bodyRow = aRows[i];
		const oBodyCol = bodyRow.cells[_11];
		if(_12 == this.cols) {
			bodyRow.appendChild(oBodyCol);
		} else {
			$(bodyRow.cells[_12]).before(oBodyCol);
		}
	}

	// move data in `colsdata` and `colOrder` properties
	if (_11 < _12) {
		this.colsdata = [
			...this.colsdata.slice(0, _11),
			...this.colsdata.slice(_11 + 1, _12),
			this.colsdata[_11],
			...this.colsdata.slice(_12),
		];
		this.colOrder = [
			...this.colOrder.slice(0, _11),
			...this.colOrder.slice(_11 + 1, _12),
			this.colOrder[_11],
			...this.colOrder.slice(_12),
		];
	} else {
		this.colsdata = [
			...this.colsdata.slice(0, _12),
			this.colsdata[_11],
			...this.colsdata.slice(_12, _11),
			...this.colsdata.slice(_11 + 1),
		];
		this.colOrder = [
			...this.colOrder.slice(0, _12),
			this.colOrder[_11],
			...this.colOrder.slice(_12, _11),
			...this.colOrder.slice(_11 + 1),
		];
	}

	this._rebuildColMaps();
	for(let i = 0; i < this.cols; i++)
		this.tHeadCols[i].setAttribute("index", i);
	if($type(this.onmove) == "function")
		this.onmove();
}

dxSTable.prototype.renameColumnById = function(id, name)
{
	this.renameColumn(this.getColById(id), name);
}

dxSTable.prototype.renameColumn = function(no, name) {
	no = this.getColOrder(no);
	if (no>=0) {
		this.colsdata[no].text = name;
		this.tHeadRow[0].cells[no].getElementsByTagName("span")[0].innerText = name;
	}
}

dxSTable.prototype.Sort = function(e)
{
	if (!this.created)
		return true;
	this.isSorting = true;
	const primarySorting = Boolean(this.sortId);
	const notSorting = e == null && !primarySorting;
	if(notSorting || e?.which === 3) {
		if(notSorting) {
			this.resizeColumn();
		}
		return true;
	}
	const sortColNo = this.getColNoById(this.sortId);
	const oldCol = primarySorting ? this.tHeadCols[(sortColNo >= 0) ? sortColNo : 0] : null;
	const col = this.tHeadCols[this.currIndex] ?? oldCol;
	const sortIdCurrent = this.getIdByCol(this.colOrder[parseInt(col.getAttribute("index"))]) ?? '';
	const toggleReverse = (oldId, oldRev) => (oldId === sortIdCurrent) ? 1 - oldRev : 0;
	if (e) {
		if (e.shiftKey && primarySorting) {
			// do secondary sort
			this.secRev = toggleReverse(this.sortId2, this.secRev);
			this.sortId2 = sortIdCurrent;
		} else {
			// do primary sort
			this.reverse = toggleReverse(this.sortId, this.reverse);
			this.sortId = sortIdCurrent;
			this.sortId2 = 'name';
			this.secRev = 0;
		}
	}
	if (this.sortId === sortIdCurrent) {
		oldCol?.classList.remove("asc", "desc");
		if (this.reverse) {
			col.classList.add("desc");
			col.classList.remove("asc");
		} else {
			col.classList.add("asc");
			col.classList.remove("desc");
		}
	}

	const n = this.rowIDs.length;
	const secondary = this.sortId2 || this.ids[0];
	const primaryCol = this.getColById(this.sortId);
	const secondaryCol = this.getColById(secondary);

	if (n > 1) {
		const isStandardSort =
			this.getSortFunc === dxSTable.prototype.getSortFunc &&
			this.getSorter === dxSTable.prototype.getSorter;
		if (isStandardSort) {
			const primaryOrder = this.reverse ? -1 : 1;
			const secondaryOrder = this.secRev ? -1 : 1;
			const primaryType = primaryCol >= 0 ? this.colsdata[this.getColNoById(this.sortId)]?.type : -1;
			const hasSecondary = secondaryCol >= 0 && secondaryCol !== primaryCol;
			const secondaryType = hasSecondary ? this.colsdata[this.getColNoById(secondary)]?.type : -1;

			const extractKey = (type, v) => {
				switch (type) {
					case TYPE_NUMBER:
					case TYPE_PROGRESS: {
						if (!v) return 0;
						const num = typeof v === 'number' ? v : parseFloat(v);
						return num === num ? num : 0;
					}
					case TYPE_STRING:
						return v == null ? "" : ("" + v).toLowerCase();
					case TYPE_STRING_LABEL: {
						const norm = theNormalizer.normalize(v);
						return norm == null ? "" : ("" + norm).toLowerCase();
					}
					case TYPE_PEERS:
					case TYPE_SEEDS: {
						if (!v) return 0;
						const s = typeof v === "string" ? v : "" + v;
						const len = s.length;
						let conn = 0, i = 0;
						while (i < len) {
							const d = s.charCodeAt(i) - 48;
							if (d < 0 || d > 9) break;
							conn = conn * 10 + d;
							i++;
						}
						let tot = 0;
						if (len > 2 && s.charCodeAt(len - 1) === 41) {
							const lp = s.lastIndexOf("(");
							if (lp >= 0) {
								for (let j = lp + 1; j < len - 1; j++) {
									const d = s.charCodeAt(j) - 48;
									if (d < 0 || d > 9) break;
									tot = tot * 10 + d;
								}
							}
						}
						return conn * 4294967296 + tot;
					}
					default:
						return 0;
				}
			};
			const isNumericType = (t) =>
				t === TYPE_NUMBER || t === TYPE_PROGRESS || t === TYPE_PEERS || t === TYPE_SEEDS;
			const isStringType = (t) =>
				t === TYPE_STRING || t === TYPE_STRING_LABEL;

			const rowIDs = this.rowIDs;
			const rowdata = this.rowdata;
			const pIsNum = isNumericType(primaryType);
			const pIsStr = isStringType(primaryType);
			const rankTable = pIsStr ? _getAsciiRankTable() : null;
			const usePrefixFast = pIsStr && primaryType === TYPE_STRING && rankTable !== null;
			const pKeys = pIsNum ? new Float64Array(n) : (pIsStr ? new Array(n) : null);
			const pPrefix = usePrefixFast ? new Float64Array(n) : null;
			const indices = new Array(n);

			if (usePrefixFast) {
				for (let i = 0; i < n; i++) {
					indices[i] = i;
					const raw = rowdata[rowIDs[i]].data[primaryCol];
					const s = raw == null ? "" : (typeof raw === "string" ? raw : "" + raw);
					pKeys[i] = s;
					const len = s.length;
					let k = 0;
					let ok = true;
					for (let j = 0; j < 7; j++) {
						let r = 0;
						if (j < len) {
							const ch = s.charCodeAt(j);
							if (ch < 128 && (r = rankTable[ch]) > 0) {
								// valid printable ASCII
							} else {
								ok = false;
								break;
							}
						}
						k = k * 128 + r;
					}
					pPrefix[i] = ok ? k : -1;
				}
			} else if (pKeys) {
				for (let i = 0; i < n; i++) {
					indices[i] = i;
					pKeys[i] = extractKey(primaryType, rowdata[rowIDs[i]].data[primaryCol]);
				}
			} else {
				for (let i = 0; i < n; i++) indices[i] = i;
			}

			// Lazily compute secondary keys only when primary keys tie
			const sIsNum = hasSecondary && isNumericType(secondaryType);
			const sIsStr = hasSecondary && isStringType(secondaryType);
			const secRankTable = (sIsStr && secondaryType === TYPE_STRING) ? _getAsciiRankTable() : null;
			const sKeys = (sIsNum || sIsStr) ? new Array(n) : null;
			const getSecKey = (idx) => {
				let k = sKeys[idx];
				if (k === undefined) {
					if (secRankTable) {
						const raw = rowdata[rowIDs[idx]].data[secondaryCol];
						k = raw == null ? "" : (typeof raw === "string" ? raw : "" + raw);
					} else {
						k = extractKey(secondaryType, rowdata[rowIDs[idx]].data[secondaryCol]);
					}
					sKeys[idx] = k;
				}
				return k;
			};

			const cmpStr = theSort._getStrComparator();

			const tieBreak = (ia, ib) => {
				if (sIsNum) {
					// NaN (Infinity - Infinity) falls through, as `||` does in theSort
					const c = getSecKey(ia) - getSecKey(ib);
					if (c) return c * secondaryOrder;
				} else if (sIsStr) {
					const a = getSecKey(ia), b = getSecKey(ib);
					if (a !== b) {
						const c = secRankTable
							? _compareAsciiWithRank(a, b, 0, secRankTable)
							: cmpStr(a, b);
						if (c !== 0) return c * secondaryOrder;
					}
				}
				return theSort.Default(rowIDs[ia], rowIDs[ib]);
			};

			if (pIsNum) {
				if (primaryOrder === 1) {
					indices.sort((ia, ib) => (pKeys[ia] - pKeys[ib]) || tieBreak(ia, ib));
				} else {
					indices.sort((ia, ib) => (pKeys[ib] - pKeys[ia]) || tieBreak(ia, ib));
				}
			} else if (usePrefixFast) {
				const cmpPrefixAsc = (ia, ib) => {
					const pa = pPrefix[ia], pb = pPrefix[ib];
					if (pa >= 0 && pb >= 0) {
						if (pa !== pb) return pa - pb;
						const a = pKeys[ia], b = pKeys[ib];
						const lenA = a.length, lenB = b.length;
						const minLen = lenA < lenB ? lenA : lenB;
						for (let i = 7; i < minLen; i++) {
							const ca = a.charCodeAt(i), cb = b.charCodeAt(i);
							if (ca !== cb) {
								if (ca < 128 && cb < 128) {
									const ra = rankTable[ca], rb = rankTable[cb];
									if (ra > 0 && rb > 0) {
										if (ra !== rb) return ra - rb;
										continue;
									}
								}
								return _localeCompareStr(a.toLowerCase(), b.toLowerCase()) || tieBreak(ia, ib);
							}
							if (ca >= 128)
								return _localeCompareStr(a.toLowerCase(), b.toLowerCase()) || tieBreak(ia, ib);
						}
						if (lenA !== lenB) {
							const nextC = lenA > minLen ? a.charCodeAt(minLen) : b.charCodeAt(minLen);
							if (nextC >= 128)
								return _localeCompareStr(a.toLowerCase(), b.toLowerCase()) || tieBreak(ia, ib);
							return lenA - lenB;
						}
						return tieBreak(ia, ib);
					}
					const a = pKeys[ia].toLowerCase(), b = pKeys[ib].toLowerCase();
					return (a === b ? 0 : _localeCompareStr(a, b)) || tieBreak(ia, ib);
				};
				const cmpPrefixDesc = (ia, ib) => {
					const pa = pPrefix[ia], pb = pPrefix[ib];
					if (pa >= 0 && pb >= 0) {
						if (pa !== pb) return pb - pa;
						const a = pKeys[ib], b = pKeys[ia];
						const lenA = a.length, lenB = b.length;
						const minLen = lenA < lenB ? lenA : lenB;
						for (let i = 7; i < minLen; i++) {
							const ca = a.charCodeAt(i), cb = b.charCodeAt(i);
							if (ca !== cb) {
								if (ca < 128 && cb < 128) {
									const ra = rankTable[ca], rb = rankTable[cb];
									if (ra > 0 && rb > 0) {
										if (ra !== rb) return ra - rb;
										continue;
									}
								}
								return _localeCompareStr(a.toLowerCase(), b.toLowerCase()) || tieBreak(ia, ib);
							}
							if (ca >= 128)
								return _localeCompareStr(a.toLowerCase(), b.toLowerCase()) || tieBreak(ia, ib);
						}
						if (lenA !== lenB) {
							const nextC = lenA > minLen ? a.charCodeAt(minLen) : b.charCodeAt(minLen);
							if (nextC >= 128)
								return _localeCompareStr(a.toLowerCase(), b.toLowerCase()) || tieBreak(ia, ib);
							return lenA - lenB;
						}
						return tieBreak(ia, ib);
					}
					const a = pKeys[ia].toLowerCase(), b = pKeys[ib].toLowerCase();
					return (a === b ? 0 : _localeCompareStr(b, a)) || tieBreak(ia, ib);
				};

				// Bucket by first-char rank (0..96) for large ASCII lists to cut O(N log N) comparisons
				let allAsciiFirst = n >= 512;
				if (allAsciiFirst) {
					for (let i = 0; i < n; i++) {
						if (pPrefix[i] < 0) { allAsciiFirst = false; break; }
					}
				}
				if (allAsciiFirst) {
					const buckets = new Array(97);
					for (let i = 0; i < n; i++) {
						const s = pKeys[i];
						const b = s.length > 0 ? rankTable[s.charCodeAt(0)] : 0;
						let arr = buckets[b];
						if (!arr) { arr = []; buckets[b] = arr; }
						arr.push(i);
					}
					const cmp = primaryOrder === 1 ? cmpPrefixAsc : cmpPrefixDesc;
					const sorted = new Array(n);
					let outPos = 0;
					if (primaryOrder === 1) {
						for (let b = 0; b < 97; b++) {
							const arr = buckets[b];
							if (!arr) continue;
							if (arr.length > 1) arr.sort(cmp);
							for (let j = 0, bl = arr.length; j < bl; j++) sorted[outPos++] = rowIDs[arr[j]];
						}
					} else {
						for (let b = 96; b >= 0; b--) {
							const arr = buckets[b];
							if (!arr) continue;
							if (arr.length > 1) arr.sort(cmp);
							for (let j = 0, bl = arr.length; j < bl; j++) sorted[outPos++] = rowIDs[arr[j]];
						}
					}
					this.rowIDs = sorted;
					this.isSorting = false;
					this.refreshRows();
					if($type(this.onsort) == "function")
						setTimeout(() => this.onsort());
					return(false);
				}
				indices.sort(primaryOrder === 1 ? cmpPrefixAsc : cmpPrefixDesc);
			} else if (pIsStr) {
				if (primaryOrder === 1) {
					indices.sort((ia, ib) => {
						const a = pKeys[ia], b = pKeys[ib];
						return (a === b ? 0 : cmpStr(a, b)) || tieBreak(ia, ib);
					});
				} else {
					indices.sort((ia, ib) => {
						const a = pKeys[ia], b = pKeys[ib];
						return (a === b ? 0 : cmpStr(b, a)) || tieBreak(ia, ib);
					});
				}
			} else {
				indices.sort(tieBreak);
			}

			const sorted = new Array(n);
			for (let i = 0; i < n; i++) sorted[i] = rowIDs[indices[i]];
			this.rowIDs = sorted;
		} else {
			const rowdata = this.rowdata;
			const primarySort = this.getSortFunc(
				this.sortId,
				this.reverse,
				primaryCol >= 0 ? (x => rowdata[x]?.data[primaryCol]) : (() => undefined)
			);
			const secondarySort = (secondaryCol >= 0 && secondaryCol !== primaryCol)
				? this.getSortFunc(secondary, this.secRev, x => rowdata[x]?.data[secondaryCol])
				: null;
			this.rowIDs.sort((x, y) =>
				primarySort(x, y) || (secondarySort ? secondarySort(x, y) : 0) || theSort.Default(x, y)
			);
		}
	}

	this.isSorting = false;
	this.refreshRows();
	if($type(this.onsort) == "function")
		setTimeout(() => this.onsort());
	return(false);
}

dxSTable.prototype.getSorter = function(colType, valMapping)
{
	const peerSort = (x,y) => theSort.PeersConnected(x,y) || theSort.PeersTotal(x,y);
	const sorter = {
		[TYPE_STRING]: theSort.AlphaNumeric,
		[TYPE_STRING_LABEL]: (x, y) => theSort.NormalizedAlphaNumeric(x, y),
		[TYPE_PROGRESS]: theSort.Numeric,
		[TYPE_NUMBER]: theSort.Numeric,
		[TYPE_PEERS]: peerSort,
		[TYPE_SEEDS]: peerSort
	}[colType];
	return sorter ?
		((x, y) => sorter(valMapping(x), valMapping(y)))
		: ((_) => 0);
}

dxSTable.prototype.getSortFunc = function(id, reverse, valMapping)
{
	const order = reverse ? -1 : 1;
	const sorter = this.getSorter(this.colsdata[this.getColNoById(id)]?.type, valMapping);
	return (x,y) => order * sorter(x, y);
}

// Precomputed case-insensitive UCA / en-US collation ranks for printable ASCII (codes 32..126),
// matching new Intl.Collator('en').compare(a.toLowerCase(), b.toLowerCase()) with zero ICU cost.
var _EN_ASCII_RANK_CI = new Int16Array([
	0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,
	1,7,11,23,33,24,22,10,12,13,19,27,4,3,9,20,
	34,35,36,37,38,39,40,41,42,43,6,5,28,29,30,8,
	18,44,46,48,50,52,54,56,58,60,62,64,66,68,70,72,
	74,76,78,80,82,84,86,88,90,92,94,14,21,15,26,2,
	25,44,46,48,50,52,54,56,58,60,62,64,66,68,70,72,
	74,76,78,80,82,84,86,88,90,92,94,16,31,17,32,0
]);
var _alphaCollator = undefined;
var _asciiRankTable = undefined;

function _getAlphaCollator()
{
	if (_alphaCollator === undefined)
		_alphaCollator = (typeof Intl !== "undefined" && Intl.Collator) ? new Intl.Collator() : null;
	return _alphaCollator;
}

function _getAsciiRankTable()
{
	if (_asciiRankTable !== undefined)
		return _asciiRankTable;
	// The table must agree with the collator localeCompare() uses, which is
	// the default locale's, not necessarily navigator.language.
	const c = _getAlphaCollator();
	if (!c) {
		_asciiRankTable = null;
		return null;
	}
	if (/^en(?:-|$)/i.test(c.resolvedOptions().locale)) {
		_asciiRankTable = _EN_ASCII_RANK_CI;
		return _asciiRankTable;
	}
	const chars = [];
	for (let code = 32; code < 127; code++) chars.push(String.fromCharCode(code));
	chars.sort(c.compare);
	const rank = new Int16Array(128);
	for (let i = 0; i < chars.length; i++) rank[chars[i].charCodeAt(0)] = i + 1;
	for (let code = 65; code <= 90; code++) rank[code] = rank[code + 32];
	// A per-character rank cannot express contractions ("aa" in Danish, "cs"
	// in Hungarian, "lj" in Croatian) or letters equal at the primary level
	// ("y" and "i" in Lithuanian). Every two-letter string must sort the same
	// way under both, or the locale goes through the collator.
	const pairs = [];
	for (let a = 97; a <= 122; a++)
		for (let b = 97; b <= 122; b++)
			pairs.push(String.fromCharCode(a, b));
	pairs.sort(c.compare);
	for (let i = 1; i < pairs.length; i++) {
		if (_compareAsciiWithRank(pairs[i - 1], pairs[i], 0, rank) > 0) {
			_asciiRankTable = null;
			return null;
		}
	}
	_asciiRankTable = rank;
	return rank;
}

function _localeCompareStr(a, b)
{
	const c = _getAlphaCollator();
	return c ? c.compare(a, b) : a.localeCompare(b);
}

function _compareAsciiWithRank(a, b, startIdx, rank)
{
	const lenA = a.length;
	const lenB = b.length;
	const minLen = lenA < lenB ? lenA : lenB;
	for (let i = startIdx; i < minLen; i++) {
		const ca = a.charCodeAt(i);
		const cb = b.charCodeAt(i);
		if (ca !== cb) {
			if (ca < 128 && cb < 128) {
				const ra = rank[ca];
				const rb = rank[cb];
				if (ra > 0 && rb > 0) {
					if (ra !== rb) return ra - rb;
					continue;
				}
			}
			return _localeCompareStr(a.toLowerCase(), b.toLowerCase());
		}
		if (ca >= 128)
			return _localeCompareStr(a.toLowerCase(), b.toLowerCase());
	}
	if (lenA === lenB) return 0;
	const nextC = lenA > minLen ? a.charCodeAt(minLen) : b.charCodeAt(minLen);
	if (nextC >= 128)
		return _localeCompareStr(a.toLowerCase(), b.toLowerCase());
	return lenA - lenB;
}

function _makeStrComparator()
{
	const rank = _getAsciiRankTable();
	if (!rank) return _localeCompareStr;
	return function(a, b) {
		return _compareAsciiWithRank(a, b, 0, rank);
	};
}

var _cachedStrComparator = null;

var theSort =
{
	_getStrComparator: function()
	{
		if (!_cachedStrComparator)
			_cachedStrComparator = _makeStrComparator();
		return _cachedStrComparator;
	},
	_compareStr: function(a, b)
	{
		return theSort._getStrComparator()(a, b);
	},
	Default: function(x, y)
	{
		if(x==null) x = "";
		if(y==null) y = "";
		var a = x + "";
		var b = y + "";
		return((a < b) ? -1 : (a > b) ? 1 : 0);
	},
	Numeric: function(x, y)
	{
		return(ir(x) - ir(y));
	},
	AlphaNumeric: function(x, y)
	{
		if(x==null) x = "";
		if(y==null) y = "";
		var a = (x + "").toLowerCase();
		var b = (y + "").toLowerCase();
		return(theSort._compareStr(a, b));
	},
	NormalizedAlphaNumeric: function(x, y)
	{
		return this.AlphaNumeric(theNormalizer.normalize(x), theNormalizer.normalize(y));
	},
	PeersTotal: function(x, y)
	{
		return( this.Numeric( this.PeerValue(x,this.peers_total_re), this.PeerValue(y,this.peers_total_re) ) );
	},
	PeersConnected: function(x, y)
	{
		return( this.Numeric( this.PeerValue(x,this.peers_connected_re), this.PeerValue(y,this.peers_connected_re) ) );
	},
	PeerValue: function(x,pcre)
	{
		var val = ((x || '')+"").match(pcre);
		return( val ? val[1] : 0 );
	},

	peers_total_re: /\((\d+)\)$/,
	peers_connected_re: /^(\d+)/
};

dxSTable.prototype.init = function() {
	this.assignEvents();
	this.setAlignment();
}

dxSTable.prototype.setBodyState = function(v) {
	if (v === "visible" && !this._bodyHidden)
		return;
	this._bodyHidden = (v !== "visible");
	const tbody = this._tBodyEl || this.tBody[0];
	if (!tbody)
		return;
	if (tbody.style.visibility !== v)
		tbody.style.visibility = v;
	const domRows = tbody.rows;
	const rowcount = domRows.length;
	if (!rowcount)
		return;
	const colcount = this.cols;
	for(var i = 0; i < colcount; i++)
	{
		if((this.colsdata[i].type==TYPE_PROGRESS) && this.colsdata[i].enabled)
		{
			for(var j = 0; j < rowcount; j++)
			{
				const td = domRows[j].cells[i];
				if(td && td.lastChild)
				{
					const vis = (iv(td.getAttribute("rawvalue"))==0) ? "hidden" : v;
					if (td.lastChild.style.visibility !== vis)
						td.lastChild.style.visibility = vis;
				}
			}
		}
	}
}

dxSTable.prototype.assignEvents = function()
{
	var self = this;
	this.scrollTimeout = 0;
	this.scrollTop = 0;
	this.scrollDiff = 0;
	this.scOdd = null;
	this.isScrolling = false;

	$(this.dBody).on("scroll", function(e) {
			var maxRows = self.getMaxRows();
			if (self.scrollTop != self.dBody.scrollTop) {
				self.scOdd = null;
				self.scrollDiff = self.scrollTop - self.dBody.scrollTop;
				self.scrollTop = self.dBody.scrollTop;
				if (
					self.isScrolling ||
					(!self.noDelayingDraw &&
						Math.abs(self.scrollDiff) > self.TR_HEIGHT*3 &&
						(self.viewRows > maxRows))
				) {
					self.isScrolling = true;
					if (self.scrollTimeout !== 0)
						clearTimeout(self.scrollTimeout);
					self.scrollTimeout = setTimeout( function() {
						self.scrollTimeout = 0;
						self.isScrolling = false;
						self.pendingSync.scroll = true;
						self.syncDOMAsync();
					}, 500);
					self.syncDOMAsync();
				}
				self.pendingSync.scroll = true;
				self.syncDOMAsync();
			}
	});
	this.tHeadRow.on("mousemove", (ev) => {
		if (this.isResizing || this.isMoving) return;

		// get the cell currently being hovered over and its index number
		const currCell = ev.target.closest("td");  // find the containing cell element
		this.currIndex = Array.from(this.tHeadCols).indexOf(currCell);

		// get the X coordinate within the entire header row
		let mouseX = ev.clientX + this.dBody.scrollLeft - this.dCont.offset().left;
		for (let i = 0; i < this.currIndex; i++) {
			mouseX -= this.tHeadCols[i].offsetWidth;
		}

		const delta = 8;
		if (mouseX < delta) {
			// cursor near left border - drag to resize PREVIOUS header cell
			this.hotCell = this.currIndex - 1;
			// can't resize if cursor near the left border of the first cell
			currCell.style.cursor = (this.currIndex === 0) ? "default" : "e-resize";
		} else if (mouseX > (this.tHeadCols[this.currIndex].offsetWidth - delta)) {
			// cursor near right border - drag to resize CURRENT header cell
			this.hotCell = this.currIndex;
			currCell.style.cursor = "e-resize";
		} else {
			// cursor on the cell body - drag to move CURRENT header cell
			this.hotCell = -1;
			currCell.style.cursor = "default";
		}
	});
	if(!$.support.touchPrimary)
		this.dCont.on('mousedown', function(e) { self.bindKeys(); } );
}

dxSTable.prototype.colDrag = function(e) {
	noty("`dxSTable.colDrag()` is deprecated. Please use either `dxSTable.colDragResize()` or `dxSTable.colDragMove()` instead.");
	this.colDragResize(e);
}

dxSTable.prototype.colDragResize = function(e) {
	const o = this.tHeadCols[this.hotCell];
	const nw = o.clientWidth + e.originalEvent.movementX;
	if (nw < 10) {
		return(true);
	}
	this.colsdata[this.hotCell].width = nw;
	this._colsSized = false;
	o.style.width = nw + "px";
	document.body.style.cursor = "e-resize";

	this.colReszObj
		.css({left: o.offsetLeft + nw})
		.show();
	this.resizeColumn();

	try { document.selection.empty(); } catch(ex) {}
	return(false);
}

dxSTable.prototype.colDragMove = function(e) {
	const o = this.obj;
	o.show().css({left: o.offset().left - this.tHeadRow.offset().left - this.dBody.scrollLeft + e.originalEvent.movementX});
	const c = this.cols;
	let mouseX = e.clientX - this.dCont.offset().left + this.dBody.scrollLeft;
	for (let i = 0; i < c; i++) {
		if (mouseX < this.tHeadCols[i].offsetWidth) {
			this.currIndex = i;
			break;
		}
		mouseX -= this.tHeadCols[i].offsetWidth;
	}
	if ((this.currIndex === c - 1) && (this.tHeadCols[c - 1].offsetWidth - mouseX < 16)) {
		// cursor on the last header cell AND near the right border (less than 16px to the border)
		this.sepobj.show().css("left", this.tHeadCols[c - 1].offsetLeft + this.tHeadCols[c - 1].offsetWidth - this.dBody.scrollLeft - 1);
		this.indexNew = this.currIndex + 1;
	} else {
		this.sepobj.show().css("left", this.tHeadCols[this.currIndex].offsetLeft - this.dBody.scrollLeft);
		this.indexNew = this.currIndex;
	}
}

dxSTable.prototype.colDragEnd = function(e) {
	noty("`dxSTable.colDragEnd()` is deprecated. Please use either `dxSTable.colDragResizeEnd()` or `dxSTable.colDragMoveEnd()` instead.");
	this.colDragResizeEnd(e);
}

dxSTable.prototype.colDragResizeEnd = function(e) {
	if ($type(this.onresize) === "function")
		this.onresize();
	this.rowCover.hide();
	this.colReszObj.hide();
	document.body.style.cursor = "default";
	return(false);
}

dxSTable.prototype.colDragMoveEnd = function(e) {
	try {
		this.obj.css("cursor", "default");
		this.moveColumn(this.index, this.indexNew);
	} catch(ex) {}
	this.index = -1;
	this.indexNew = -1;
	this.isMoving = false;
	this.obj.hide();
	this.sepobj.hide();
	return false;
}

dxSTable.prototype.scrollPos = function()
{
	this.scp.style.display = "block";
	var mni = Math.floor(this.dBody.scrollTop / this.TR_HEIGHT);
	var mxi = mni + Math.floor(this.tBody.height() / this.TR_HEIGHT);
	var mid = Math.floor((mni + mxi) / 2);
	if(mid > this.viewRows)
		mid = this.viewRows - 1;
	var vr =- 1;
	var str = "";

	const rowcount = this.rows;
	for(var i = 0; i < rowcount; i++)
	{
		var id = this.rowIDs[i];
		var r = this.rowdata[id];
		if($type(r) && r.enabled)
		{
			vr++;
			if(vr == mid)
			{
				str = r.data[0];
				break;
			}
		}
	}
	this.scp.innerHTML = escapeHTML("Current Row: " + str);
}

dxSTable.prototype.getMaxRows = function()
{
	return this.maxRows
		? this.viewRows
		: Math.ceil(Math.min(this.tBody.height(), this.dCont.height()) / this.TR_HEIGHT);
}

dxSTable.prototype._updateRecycledRow = function(tr, cols, sId, icon, attr)
{
	if (sId != null) {
		if (tr.id !== sId) tr.id = sId;
	} else if (tr.id) {
		tr.removeAttribute("id");
	}
	const newRowTitle = cols[0] != null ? String(cols[0]) : "";
	if (tr.title !== newRowTitle) {
		if (cols[0] != null) tr.title = newRowTitle;
		else tr.removeAttribute("title");
	}

	// Clear previous custom attributes and apply new ones
	if (tr._customAttrs) {
		for (let i = 0; i < tr._customAttrs.length; i++) {
			const name = tr._customAttrs[i];
			if (!attr || attr[name] == null)
				tr.removeAttribute(name);
		}
		tr._customAttrs = null;
	}
	if (attr) {
		let attrNames = null;
		for (const k in attr) {
			const v = attr[k];
			if (v != null) {
				const sv = String(v);
				if (tr.getAttribute(k) !== sv)
					tr.setAttribute(k, sv);
				if (k !== "id" && k !== "title") {
					if (!attrNames) attrNames = [];
					attrNames.push(k);
				}
			}
		}
		if (attrNames) tr._customAttrs = attrNames;
	}

	const data = this.rowdata[sId] ? this.ensureFmtData(sId) : {};
	const colCount = this.cols;
	const colOrder = this.colOrder;
	const colsdata = this.colsdata;
	const cells = tr.cells;
	const defaultSetText = this.setCellText === dxSTable.prototype.setCellText;

	for (let i = 0; i < colCount; i++) {
		const index = colOrder[i];
		const cdat = colsdata[i];
		const td = cells[i];
		const celldata = data[index] || '';
		if (cdat.type === TYPE_PROGRESS) {
			const rawvalue = cols[index] || '';
			if (td._lastRawVal !== rawvalue) {
				td._lastRawVal = rawvalue;
				td.setAttribute("rawvalue", rawvalue);
			}
			if (td._lastText !== celldata) {
				td._lastText = celldata;
				this._setCellTextEl(td.firstChild, cdat.type, celldata);
				const meter = td.lastChild;
				const ps = this.progressStyle(celldata);
				meter.style.width = ps.width;
				meter.style.backgroundColor = ps['background-color'];
				meter.style.visibility = ps.visibility;
			}
		} else {
			const div = td.firstChild;
			if (i === 0) {
				const textChanged = !defaultSetText || td._lastText !== celldata;
				const iconChanged = td._lastIcon !== icon;
				if (textChanged || iconChanged) {
					const oldIcon = div.firstElementChild && div.firstElementChild.classList.contains("stable-icon")
						? div.firstElementChild : null;
					if (textChanged) {
						td._lastText = celldata;
						if (oldIcon) oldIcon.remove();
						this._setCellTextEl(div, cdat.type, celldata);
						if (icon) {
							if (oldIcon && this.createIcon === dxSTable.prototype.createIcon && $type(icon) !== "object") {
								if (td._lastIcon !== icon) {
									oldIcon.className = "stable-icon " + icon;
									oldIcon.style.backgroundImage = "";
									oldIcon.style.backgroundSize = "";
								}
								div.insertBefore(oldIcon, div.firstChild);
							} else {
								const iconEl = this._createIconEl(icon);
								if (iconEl) {
									if (typeof iconEl === "string")
										div.insertAdjacentHTML("afterbegin", iconEl);
									else
										div.insertBefore(iconEl, div.firstChild);
								}
							}
						}
						td._lastIcon = icon;
					} else if (iconChanged) {
						td._lastIcon = icon;
						if (icon && oldIcon && this.createIcon === dxSTable.prototype.createIcon && $type(icon) !== "object") {
							oldIcon.className = "stable-icon " + icon;
							oldIcon.style.backgroundImage = "";
							oldIcon.style.backgroundSize = "";
						} else {
							if (oldIcon) oldIcon.remove();
							if (icon) {
								const iconEl = this._createIconEl(icon);
								if (iconEl) {
									if (typeof iconEl === "string")
										div.insertAdjacentHTML("afterbegin", iconEl);
									else
										div.insertBefore(iconEl, div.firstChild);
								}
							}
						}
					}
				}
			} else if (!defaultSetText || td._lastText !== celldata) {
				td._lastText = celldata;
				this._setCellTextEl(div, cdat.type, celldata);
			}
			if (cdat.titled) {
				if (td._lastTitle !== celldata) {
					td._lastTitle = celldata;
					if (celldata) td.setAttribute("title", celldata);
					else td.removeAttribute("title");
				}
			}
		}
	}
	return tr;
}

dxSTable.prototype.refreshRows = function( height, fromScroll )
{
	if (this.isScrolling || !this.created)
		return;

	// Measured once per refresh, not once per table: the "compact rows"
	// setting and the zoom level change it on a live page.
	this._trHeight = 0;
	const trHeight = this.TR_HEIGHT;
	const dBody = this.dBody;
	const scrollTop = fromScroll ? dBody.scrollTop : (this.scrollTop || 0);
	if (fromScroll) this.scrollTop = scrollTop;
	const extra = this.noDelayingDraw ? 16 : 4;
	const mni = Math.max(
		0,
		// floor to the neareast even number to keep alternating background color consistent
		Math.floor(scrollTop / (trHeight * 2)) * 2 - extra,
	);
	// Measured every time: the list's height follows the window, the splitter
	// and the details panel, and none of those call resize().
	var bodyH = dBody.clientHeight;
	if (bodyH > trHeight * 2) this._cachedBodyH = bodyH;
	else if (this._cachedBodyH) bodyH = this._cachedBodyH;
	const mxi = Math.min(
		this.viewRows,
		Math.ceil((scrollTop + bodyH) / trHeight) + extra,
	);
	if (fromScroll && (mni==this.mni && mxi==this.mxi))
		return;

	this.mni = mni;
	this.mxi = mxi;

	const tbodyEl = this._tBodyEl || this.tBody[0];
	const rowIDs = this.rowIDs;
	const rowdata = this.rowdata;
	const totalIDs = rowIDs.length;

	// Collect IDs to display
	const neededIDs = [];
	if (this.viewRows === totalIDs) {
		const end = Math.min(mxi, totalIDs - 1);
		for (let i = mni; i <= end; i++) {
			const id = rowIDs[i];
			if (rowdata[id]) neededIDs.push(id);
		}
	} else {
		let enabledIdx = 0;
		for (let i = 0; i < totalIDs; i++) {
			const id = rowIDs[i];
			const r = rowdata[id];
			if (r && r.enabled) {
				if (enabledIdx >= mni) {
					if (enabledIdx > mxi) break;
					neededIDs.push(id);
				}
				enabledIdx++;
			}
		}
	}

	const canRecycle = this.createRow === dxSTable.prototype.createRow;
	const domRows = tbodyEl.rows;
	const domLen = domRows.length;
	const neededLen = neededIDs.length;
	const colCount = this.cols;

	const tpadH = mni * trHeight;
	if (this._tpadHeight !== tpadH) {
		this._tpadHeight = tpadH;
		(this._tpadEl || this.tpad[0]).style.height = tpadH + "px";
	}

	// Fast path: recycle existing attached <tr> nodes in place with zero DOM detach/reattach!
	if (canRecycle && domLen === neededLen && neededLen > 0) {
		let allSameShape = true;
		for (let i = 0; i < domLen; i++) {
			if (domRows[i].cells.length !== colCount) {
				allSameShape = false;
				break;
			}
		}
		if (allSameShape) {
			for (let i = 0; i < neededLen; i++) {
				const id = neededIDs[i];
				const tr = domRows[i];
				if (tr.id !== id) {
					const r = rowdata[id];
					this._updateRecycledRow(tr, r.data, id, r.icon, r.attr);
				}
			}
			const bpadH = Math.max(0, (this.viewRows - mxi) * trHeight);
			if (this._bpadHeight !== bpadH) {
				this._bpadHeight = bpadH;
				(this._bpadEl || this.bpad[0]).style.height = bpadH + "px";
			}
			this.refreshSelection();
			if (!fromScroll || !this._colsSized)
				this.resizeColumn();
			return;
		}
	}

	const neededSet = new Set(neededIDs);
	const existing = new Map();
	const recyclable = [];
	for (let i = 0; i < domLen; i++) {
		const tr = domRows[i];
		if (tr.id && neededSet.has(tr.id)) {
			existing.set(tr.id, tr);
		} else if (tr.cells.length === colCount) {
			recyclable.push(tr);
		}
	}

	const viewRows = new Array(neededLen);
	let recycleIdx = 0;
	for (let i = 0; i < neededLen; i++) {
		const id = neededIDs[i];
		const kept = existing.get(id);
		if (kept) {
			viewRows[i] = kept;
		} else {
			const r = rowdata[id];
			if (canRecycle && recycleIdx < recyclable.length) {
				viewRows[i] = this._updateRecycledRow(recyclable[recycleIdx++], r.data, id, r.icon, r.attr);
			} else {
				viewRows[i] = this.createRow(r.data, id, r.icon, r.attr);
			}
		}
	}

	tbodyEl.replaceChildren(...viewRows);
	const bpadH = Math.max(0, (this.viewRows - mxi) * trHeight);
	if (this._bpadHeight !== bpadH) {
		this._bpadHeight = bpadH;
		(this._bpadEl || this.bpad[0]).style.height = bpadH + "px";
	}

	this.refreshSelection();
	if (!fromScroll || !this._colsSized)
		this.resizeColumn();
}

dxSTable.prototype.keyEvents = function(e)
{
	var self = e.data;
	if(!e.fromTextCtrl && !theDialogManager.isModalState())
	{
		var c = e.which;
		if((browser.isKonqueror && c == 127) || (c == 46)) {
			// Delete key
			if ($type(self.ondelete) === "function")
				self.ondelete();
		} else if (e.metaKey) {
			switch(c)
			{
				case 65:
				{
					self.fillSelection();
					if($type(self.onselect) == "function")
						self.onselect(e);
					return(false);
				}
				case 90:
				{
					self.clearSelection();
					if($type(self.onselect) == "function")
						self.onselect(e);
					return(false);
	            		}
        	 	}
	      	}
	}
}

dxSTable.prototype.selectRow = function(e, row)
{
	if(!$.support.touchPrimary)
		this.bindKeys();

	const targetId = row.id;
	const rightClick = e.which === 3;
	if (!(rightClick && this.rowSel[targetId])) {
		const toggle = e.metaKey;
		const range = e.shiftKey;
		const oldSel = this.stSel ?? [];
		const anchor = oldSel.length ? oldSel[toggle ? oldSel.length-1 : 0] : null;
		let selection = [];

		if (range && anchor && anchor !== targetId) {
			// range selection
			let behindAnchor = false;
			let behindTarget = false;
			let reverse = false;
			for(let i = 0; i < this.rowIDs.length; i++)
			{
				const id = this.rowIDs[i];
				behindAnchor |= anchor === id;
				behindTarget |= targetId === id;
				reverse |= behindTarget && !behindAnchor;

				if (
					(behindAnchor || behindTarget)
					&& !(toggle && this.rowSel[id])
					&& this.rowdata[id].enabled
				) {
					if (reverse) {
						selection.unshift(id);
					} else {
						selection.push(id);
					}
				}
				if (behindAnchor && behindTarget) {
					break;
				}
			}
		} else {
			selection = [targetId];
		}

		if (toggle) {
			const selSet = new Set(selection);
			// unselect ids if already selected
			selection = oldSel.filter(id => !selSet.has(id)).concat(
				selection.filter(id => !this.rowSel[id])
			);
		}
		const fullSelSet = new Set(selection);
		for (const id in this.rowSel) {
			this.rowSel[id] = fullSelSet.has(id);
		}
		this.selCount = fullSelSet.size;
		this.stSel = selection;
		this.markSelectionDirty();
	}

	if($type(this.onselect) == "function")
		this.onselect(e, targetId);
	return(false);
}

dxSTable.prototype.setRowById = function(ids, sId, icon, attr)
{
	return (sId in this.rowdata)
		? Boolean(this.setValuesByIds(sId, ids) + this.setIcon(sId, icon) + this.setAttr(sId, attr))
		: this.addRowById(ids, sId, icon, attr);
}

dxSTable.prototype.addRowById = function(ids, sId, icon, attr)
{
	if (this._isStdTrtCols) {
		return this.addRow([
			ids.name ?? null, ids.status ?? null, ids.size ?? null,
			ids.done ?? null, ids.downloaded ?? null, ids.uploaded ?? null,
			ids.ratio ?? null, ids.dl ?? null, ids.ul ?? null,
			ids.eta ?? null, ids.label ?? null, ids.peers ?? null,
			ids.seeds ?? null, ids.priority ?? null, ids.created ?? null,
			ids.remaining ?? null, ids.save_path ?? null,
		], sId, icon, attr);
	}
	const colIds = this.ids;
	const len = colIds.length;
	const cols = new Array(len);
	for (let i = 0; i < len; i++) {
		const v = ids[colIds[i]];
		cols[i] = v !== undefined && v !== null ? v : null;
	}
	return this.addRow(cols, sId, icon, attr);
}

dxSTable.prototype._releaseRenderedRow = function(sId)
{
	// A replacement can reuse the id before the next DOM sync. Both paths
	// in refreshRows() would otherwise keep the old cells unchanged.
	const tr = document.getElementById(sId);
	if (tr && tr.parentNode === (this._tBodyEl || this.tBody[0]))
		tr.removeAttribute("id");
}

dxSTable.prototype.addRow = function(cols, sId, icon, attr)
{
	if ((attr && ('id' in attr) && attr.id !== sId) || cols.length !== this.cols)
	{
		console.error(`Invalid input to addRow: attr.id: '${attr?.id}' sId: '${sId}' cols: ${cols}`);
		return false;
	}
	if (sId in this.rowdata) {
		this._releaseRenderedRow(sId);
	} else if (this._rowCount !== undefined) {
		this._rowCount++;
	}
	this.rowdata[sId] = {"data" : cols, "icon" : icon, "attr" : attr, "enabled" : true, fmtdata: null};
	this.rowSel[sId] = false;
	this.rowIDs.push(sId);

	this.viewRows++;

	this.markViewRowsChange(sId, 1);
	return true;
}

dxSTable.prototype.ensureFmtData = function(sId)
{
	const r = this.rowdata[sId];
	if (!r) return {};
	if (!r.fmtdata)
		r.fmtdata = this.format(this, r.data.slice(0));
	return r.fmtdata;
}

dxSTable.prototype.createIconHTML = function(icon) {
	// TODO: deprecated, remove this method in v6
	noty("Deprecation warning: `dxSTable.createIconHTML()` is deprecated. Please use `dxSTable.createIcon()` instead.");
	return this.createIcon(icon)[0].outerHTML;
}

dxSTable.prototype._createIconEl = function(icon) {
	if (!icon) return null;
	if (this.createIcon !== dxSTable.prototype.createIcon) {
		const res = this.createIcon(icon);
		if (!res) return null;
		return res[0] || res;
	}
	const span = document.createElement("span");
	if ($type(icon) === "object") {
		span.className = "stable-icon";
		span.style.backgroundImage = `url(${icon.src})`;
		span.style.backgroundSize = "contain";
	} else {
		span.className = "stable-icon " + icon;
	}
	return span;
}

dxSTable.prototype.createIcon = function(icon) {
	if (!icon) return "";
	const iconObj = $("<span>").addClass("stable-icon");
	if ($type(icon) === "object") {
		return iconObj.css({
			"background-image": `url(${icon.src})`,
			"background-size": "contain",
		});
	} else {
		return iconObj.addClass(icon).css("background-image", "");
	}
}

// Writes a formatted value into a cell's text element. createRow() and the
// in-place update in syncDOM() both go through here, so a cell shows the same
// thing however it was filled. The value is always text, except that in a
// TYPE_STRING_LABEL column, once escaped, a trailing `label` (as
// theNormalizer.normalize() appends it) is shown as <code>.
dxSTable.prototype.setCellText = function(el, type, val)
{
	if (type === TYPE_PROGRESS)
		return el.text(val);
	if (type === TYPE_STRING_LABEL)
		return el.html(escapeHTML(val || " ").replace(/`(.*?)`$/, '<code>$1</code>'));
	return el.text(val || " ");
}

dxSTable.prototype._setCellTextEl = function(el, type, val)
{
	if (this.setCellText !== dxSTable.prototype.setCellText) {
		this.setCellText($(el), type, val);
		return;
	}
	if (type === TYPE_PROGRESS) {
		el.textContent = val;
	} else if (type === TYPE_STRING_LABEL) {
		const str = val || " ";
		const escaped = escapeHTML(str);
		const replaced = escaped.replace(/`(.*?)`$/, '<code>$1</code>');
		if (replaced === escaped) {
			el.textContent = str;
		} else {
			el.innerHTML = replaced;
		}
	} else {
		el.textContent = val || " ";
	}
}

dxSTable.prototype.createRow = function(cols, sId, icon, attr) {
	const tr = document.createElement("tr");
	if (sId != null)
		tr.id = sId;
	if (cols[0] != null)
		tr.title = cols[0];
	if (attr) {
		let attrNames = null;
		for (const k in attr) {
			const v = attr[k];
			if (v != null) {
				tr.setAttribute(k, v);
				if (k !== "id" && k !== "title") {
					if (!attrNames) attrNames = [];
					attrNames.push(k);
				}
			}
		}
		if (attrNames) tr._customAttrs = attrNames;
	}
	const data = this.rowdata[sId] ? this.ensureFmtData(sId) : {};
	const colCount = this.cols;
	const colOrder = this.colOrder;
	const colsdata = this.colsdata;
	const prefix = this._colClassPrefix || `stable-${this.dCont.attr("id")}-col-`;
	const _tHeadCols = this.tHeadCols;
	const colAligns = this._colAligns;
	const ids = this.ids;

	for (let i = 0; i < colCount; i++) {
		const index = colOrder[i];
		const cdat = colsdata[i];
		const td = document.createElement("td");
		td.className = prefix + index;
		// The column's id, for CSS that styles one column's cells. A cell
		// stays with its column: moveColumn() and removeColumn() move or drop
		// it in every drawn row, and a recycled row keeps its cells, so this
		// needs no update afterwards (unlike the class, which holds the
		// column's index and goes stale when an earlier column is removed).
		const colId = ids && ids[index];
		if (colId != null)
			td.setAttribute("data-col", colId);
		if (!cdat.enabled)
			td.style.display = "none";
		const align = _tHeadCols[i] ? _tHeadCols[i].style.textAlign : (colAligns && colAligns[i]);
		if (align)
			td.style.textAlign = align;
		const celldata = data[index] || '';
		const rawvalue = cols[index] || '';
		if (cdat.type === TYPE_PROGRESS) {
			td.setAttribute("rawvalue", rawvalue);
			const span = document.createElement("span");
			span.className = "meter-text";
			span.style.overflow = "visible";
			this._setCellTextEl(span, cdat.type, celldata);
			const meter = document.createElement("div");
			meter.className = "meter-value";
			const ps = this.progressStyle(celldata);
			meter.style.width = ps.width;
			meter.style.backgroundColor = ps['background-color'];
			meter.style.visibility = ps.visibility;
			td.appendChild(span);
			td.appendChild(meter);
		} else {
			const div = document.createElement("div");
			this._setCellTextEl(div, cdat.type, celldata);
			if (i === 0) {
				const iconEl = this._createIconEl(icon);
				if (iconEl) {
					if (typeof iconEl === "string")
						div.insertAdjacentHTML("afterbegin", iconEl);
					else
						div.insertBefore(iconEl, div.firstChild);
				}
			}
			td.appendChild(div);
			// The table is table-layout:fixed with white-space:nowrap and
			// overflow:hidden, so a value wider than its column is cut off at
			// the edge with no ellipsis and no other sign that anything is
			// missing. Wrapping instead is not an option: the body is
			// virtualized and assumes every row has the same height
			// (TR_HEIGHT), so taller rows desynchronize the scroll. A column that opts in therefore carries the full
			// value as the cell's own tooltip.
			// Only when there is something to show: an empty title="" on the
			// cell would shadow the row's tooltip, which carries the name.
			if (cdat.titled && celldata) td.setAttribute("title", celldata);
		}
		tr.appendChild(td);
	}
	return tr;
}

dxSTable.prototype.removeRow = function(sId)
{
	if(!(sId in this.rowdata))
		return;
	if (this.rowdata[sId].fmtdata)
		this._releaseRenderedRow(sId);
	if (this.rowdata[sId].enabled)
		this.viewRows--;
	delete this.rowSel[sId];
	delete this.rowdata[sId];
	if (this._rowCount !== undefined)
		this._rowCount--;
	const idx = this.rowIDs.indexOf(sId);
	if (idx >= 0)
		this.rowIDs.splice(idx, 1);

	this.markViewRowsChange(sId, 0)
}

dxSTable.prototype.updateRows = function(rawRowObjs)
{
	const rowObjs = Object.fromEntries(
		Object.entries(rawRowObjs).map(
			([i,obj]) => [obj.attr?.id || i, obj])
	);
	for (const sId of Object.keys(this.rowdata))
		if (!(sId in rowObjs))
			this.removeRow(sId);
	for (const [sId, obj] of Object.entries(rowObjs))
		this.setRowById(obj, sId, obj.icon, obj.attr);
}

dxSTable.prototype.clearRows = function()
{
	this.viewRows = 0;
	this.selCount = 0;
	if (this._rowCount !== undefined)
		this._rowCount = 0;
	this.rowdata = {};
	this.rowSel = {};
	this.rowIDs = [];
	this.stSel = [];

	delete this.pendingSync.rows;
	delete this.pendingSync.dirty;
	delete this.pendingSync.dirtyCols;
	delete this.pendingSync.rowsChanged;
	delete this.pendingSync.needsSort;
	delete this.pendingSync.prows;
	delete this.pendingSync.scroll;
	this.pendingSync.clear = 1;
	this.syncDOMAsync();
}

dxSTable.prototype.setAlignment = function() {
	var i, aAlign, j, align;
	aAlign = [];
	for (let i = 0; i < this.cols; i++) {
		switch(this.colsdata[i].align) {
			case ALIGN_LEFT:
				align = "left";
				break;
			case ALIGN_CENTER:
				align = "center";
				break;
			case ALIGN_RIGHT:
				align = "right";
				break;
			case ALIGN_AUTO:
			default:
				align = (this.colsdata[i].type==TYPE_NUMBER) ? "right" : "left";
		}
		aAlign.push(align);
		this.tHeadCols[i].style.textAlign = align;
	}
	this._colAligns = aAlign;
	var col = this.tBodyCols;
	if(document.all || browser.isAppleWebKit || browser.isKonqueror)
	{
		for(i = 0; i < col.length; i++)
			col[i].align = aAlign[i];
	}
	else
	{
		var ss = null, rules = null;
		for(var n = 0, l = document.styleSheets.length; n < l; n++)
		{
			if(!document.styleSheets[n].href || (document.styleSheets[n].href.indexOf("stable.css") ==- 1))
				continue;
			try {
			ss = document.styleSheets[n];
			rules = ss.cssRules;
			} catch(e) { return; }
		}
		if(rules == null)
			return;
		if(!$type(this.colRules))
			this.colRules = new Array();
		for(j = 0; j < col.length; j++)
		{
			var k = this.colOrder[j];
			if(!this.colRules[k])
			{
				for(i = 0, l = rules.length; i < l; i++)
				{
					if((rules[i].type == CSSRule.STYLE_RULE) && (rules[i].selectorText == ".stable-" + this.dCont.attr("id") + "-col-" + k))
					{
						this.colRules[k] = rules[i];
						break;
					}
				}
			}
			if($type(this.colRules[k]))
				this.colRules[k].style.textAlign = aAlign[j];
			else
				this.colRules[k] = ss.cssRules[ss.insertRule(".stable-" + this.dCont.attr("id") + "-col-" + k + " div { text-align: " + aAlign[j] + "; }", 0)];
		}
	}
}

dxSTable.prototype.hideRow = function(sId)
{
	if(this.rowdata[sId].enabled)
	{
		this.viewRows--;
		this.rowdata[sId].enabled = false;
		this.markViewRowsChange(sId);
	}
}

dxSTable.prototype.unhideRow = function(sId)
{
	if(!this.rowdata[sId].enabled)
	{
		this.viewRows++;
		this.rowdata[sId].enabled = true;
		this.markViewRowsChange(sId);
	}
}

dxSTable.prototype.applyFilter = function(matcher)
{
	const rowIDs = this.rowIDs;
	const rowdata = this.rowdata;
	let changed = false;
	if (!matcher) {
		for (let i = 0, len = rowIDs.length; i < len; i++) {
			const r = rowdata[rowIDs[i]];
			if (r && !r.enabled) {
				r.enabled = true;
				this.viewRows++;
				changed = true;
			}
		}
	} else {
		for (let i = 0, len = rowIDs.length; i < len; i++) {
			const id = rowIDs[i];
			const r = rowdata[id];
			if (!r) continue;
			const shouldEnable = matcher(id);
			if (shouldEnable !== r.enabled) {
				r.enabled = shouldEnable;
				this.viewRows += shouldEnable ? 1 : -1;
				changed = true;
			}
		}
	}
	if (changed) {
		this.pendingSync.rowsChanged = true;
	}
	return changed;
}

dxSTable.prototype.refreshSelection = function() {
	if (this.created) {
		// Only the rendered rows are walked, so there is nothing to save by
		// trusting selCount: callers mark rows in rowSel directly.
		var rows = (this._tBodyEl || this.tBody[0]).rows, l = rows.length;
		for (var i = 0; i < l; i++) {
			if(this.rowSel[rows[i].id] == true)
				rows[i].classList.add("selected");
			else
				rows[i].classList.remove("selected");
		}
	}
}

dxSTable.prototype.clearSelection = function()
{
	for(var k in this.rowSel)
		this.rowSel[k] = false;
	this.selCount = 0;
	this.stSel = [];
	this.markSelectionDirty();
}

dxSTable.prototype.correctSelection = function()
{
	this.selCount = 0;
	for(var k in this.rowSel)
	{
		if(this.rowdata[k].enabled && this.rowSel[k])
		{
			this.selCount++;
		}
	}
}

dxSTable.prototype.fillSelection = function()
{
	this.stSel = [];
	for(var k in this.rowSel)
		if(this.rowdata[k].enabled)
		{
			this.rowSel[k] = true;
			this.stSel.push(k);
		}
	this.selCount = this.stSel.length;
	this.markSelectionDirty();
}

dxSTable.prototype.getColOrder = function(col)
{
	if (this._colToOrder) {
		const res = this._colToOrder[col];
		return res !== undefined ? res : -1;
	}
	return this.colOrder.indexOf(col);
}


dxSTable.prototype.getColById = function(id)
{
	if (this._idToCol) {
		const res = this._idToCol[id];
		return res !== undefined ? res : -1;
	}
	return this.ids.indexOf(id);
}

dxSTable.prototype.getColNoById = function(id)
{
	return this.getColOrder(this.getColById(id));
}

dxSTable.prototype.getIdByCol = function(col)
{
	return(this.ids[col]);
}

dxSTable.prototype.updateRowFrom = function(tbl,tblRow,row)
{
	var updated = this.setIcon(row,tbl.getIcon(tblRow));
	for(var i = 0; i < this.cols; i++)
	{
		if(this.setValue(row,i,tbl.getRawValue(tblRow,i)))
			updated = true;
	}
	return(updated);
}

dxSTable.prototype.getValue = function(row, col)
{
	return(row.data[this.colOrder[col]]);
}

dxSTable.prototype.getValueById = function(row, id)
{
	return(this.getRawValue(row, this.getColById(id)));
}

dxSTable.prototype.getAllEnabledValuesById = function(id)
{
	const col = this.getColById(id);
	const rowIDs = this.rowIDs;
	const rowdata = this.rowdata;
	const out = [];
	for (let i = 0, len = rowIDs.length; i < len; i++) {
		const row = rowdata[rowIDs[i]];
		if (row && row.enabled)
			out.push(row.data[col]);
	}
	return out;
}

dxSTable.prototype.getSelected = function()
{
	return this.rowIDs.filter(row => this.rowSel[row]);
}

dxSTable.prototype.getRawValue = function(row, col)
{
	return(this.rowdata[row].data[col]);
}

dxSTable.prototype.getValues = function(row)
{
	var ret = new Array();
	for(var i = 0; i < this.cols; i++)
		ret.push(this.getRawValue(row,i));
	return(ret);
}

dxSTable.prototype.setValuesById = function(row,ids,zeroFill)
{
	var ret = false;
	for(var i = 0; i < this.cols; i++)
	{
		var id = this.ids[i];
		if( $type(ids[id]) )
			ret = this.setValue(row,i,ids[id]) || ret;
		else
			if(zeroFill)
				ret = this.setValue(row,i,null) || ret;
	}
	return(ret);
}

dxSTable.prototype.setValues = function(row,arr)
{
	var ret = false;
	for(var i = 0; i < this.cols; i++)
		ret = this.setValue(row,i,arr[i]) || ret;
	return(ret);
}

dxSTable.prototype.setValuesByIds = function(row, rowObj)
{
	let changed = false;
	const ids = this.ids;
	for (let col = 0, len = ids.length; col < len; col++) {
		const propName = ids[col];
		if (propName in rowObj) {
			if (this.setValue(row, col, rowObj[propName]))
				changed = true;
		}
	}
	return changed;
}

dxSTable.prototype.setValueById = function(row, id, val)
{
	return(this.setValue(row, this.getColById(id), val));
}

dxSTable.prototype.progressStyle = function(val) {
  const nval = iv(val);
  const p = parseFloat(val) || 0;
  const sc = this.prgStartColor.channels;
  const ec = this.prgEndColor.channels;
  const r = sc[0] + iv(p * (ec[0] - sc[0]) / 100);
  const g = sc[1] + iv(p * (ec[1] - sc[1]) / 100);
  const b = sc[2] + iv(p * (ec[2] - sc[2]) / 100);
  const hex = '#' +
    (r < 16 ? '0' : '') + r.toString(16) +
    (g < 16 ? '0' : '') + g.toString(16) +
    (b < 16 ? '0' : '') + b.toString(16);
  return {
    width: `${nval}%`,
    'background-color': hex,
    visibility: nval ? 'visible' : 'hidden',
  };
}

dxSTable.prototype.setValue = function(row, col, val)
{
	const rdata = this.rowdata[row];
	if((col>=0) && rdata &&
		(typeof val === 'object' || rdata.data[col] !== val))
	{
		rdata.data[col] = val;
		const fmtdata = rdata.fmtdata;
		if (fmtdata)
		{
			let arr = [];
			arr[col] = val;
			const fmtVal = this.format(this,arr)[col];
			if(fmtdata[col] != fmtVal)
			{
				fmtdata[col] = fmtVal;
				this.markRowDirty(row, 'col', col);
			}
			else
			{
				this.markColChanged(col);
			}
		}
		else
		{
			this.markColChanged(col);
		}
		return(true);
	}
	return(false);
}

dxSTable.prototype.markColChanged = function(col)
{
	const dirtyCols = this.pendingSync.dirtyCols ?? (this.pendingSync.dirtyCols = {});
	dirtyCols[col] = 1;
	this.syncDOMAsync();
}

dxSTable.prototype.markRowDirty = function(row, fieldName, mark = 'm')
{
	const dirtyRows = this.pendingSync.dirty ?? {};
	const dirtyRow = dirtyRows[row] ?? {};
	const dirtyField = dirtyRow[fieldName] ?? {};
	dirtyField[mark] = 1;
	dirtyRow[fieldName] = dirtyField;
	dirtyRows[row] = dirtyRow;
	this.pendingSync.dirty = dirtyRows;
	this.syncDOMAsync();
}

dxSTable.prototype.markViewRowsChange = function(sId, needsSort)
{
	this.pendingSync.rowsChanged = true;
	if (needsSort)
		this.pendingSync.needsSort = true;
	const syncer = this.syncDOMHandlers;
	if (syncer.lazy && !this.pendingSync.scroll && syncer.throttle.timeoutId !== 0)
		return;
	this.syncDOMAsync();
}

dxSTable.prototype.markSelectionDirty = function()
{
	this.pendingSync.dirtySelection = true;
	this.syncDOMAsync();
}

dxSTable.prototype.syncDOM = function()
{
	if (!this.created || !this.dCont.length)
		return;
	// refreshRows() draws nothing while the table is scrolling, and this
	// consumes what it is handed, so rows added or removed mid-scroll would be
	// dropped with nothing left to ask for them again. Leave them queued: the
	// scroll timeout syncs once more when it clears isScrolling.
	const hasProws = Boolean(this.pendingSync.rowsChanged || this.pendingSync.prows);
	if (this.isScrolling && hasProws)
		return;
	const p = this.pendingSync;
	this.pendingSync = {};
	if (p.clear)
	{
		this._bpadHeight = 0;
		this._tpadHeight = 0;
		(this._bpadEl || this.bpad[0]).style.height = "0px";
		(this._tpadEl || this.tpad[0]).style.height = "0px";
		if (this.scrollTop !== 0) {
			this.scrollTop = 0;
			this.dBody.scrollTop = 0;
		}
		(this._tBodyEl || this.tBody[0]).replaceChildren();
	} else if ('scrollTo' in p) {
		if (this.scrollTop !== p.scrollTo) {
			this.scrollTop = p.scrollTo;
			this.dBody.scrollTop = p.scrollTo;
		}
	}

	const dirtyRows = (!p.clear && p.dirty) || null;
	if (dirtyRows) {
		for (const [row, marks] of Object.entries(dirtyRows)) {
			const tr = $$(row);
			const dataRow = this.rowdata[row];
			if(tr && dataRow)
			{
				// update attributes
				if ('attrRemove' in marks)
					for (const name of tr.getAttributeNames())
						if (name in marks.attrRemove)
							tr.removeAttribute(name);
				if ('attrSet' in marks)
					for (const [name, attr] of Object.entries(dataRow.attr || {}))
						if (name in marks.attrSet) {
							if (attr != null) {
								tr.setAttribute(name, attr);
								// Track custom attributes so recycling this <tr> removes them
								if (name !== "id" && name !== "title") {
									if (!tr._customAttrs) tr._customAttrs = [];
									if (!tr._customAttrs.includes(name)) tr._customAttrs.push(name);
								}
							} else {
								tr.removeAttribute(name);
							}
						}
				// update cols
				if (marks.col) {
					const fmtdata = this.ensureFmtData(row);
					for (const colStr of Object.keys(marks.col))
					{
						const col = Number.parseInt(colStr);
						const c = this.getColOrder(col);
						const td = tr.cells[c];
						if(td)
						{
							const fmtVal = fmtdata[col];
							// _updateRecycledRow() skips cells whose cached value
							// matches; what is written here no longer matches it.
							td._lastText = td._lastTitle = td._lastRawVal = undefined;
							let textEl = td.lastChild;
							if(this.colsdata[c].type==TYPE_PROGRESS)
							{
								td.setAttribute('rawvalue', dataRow.data[col]);
								const meter = td.lastChild;
								if (meter && meter.classList && meter.classList.contains('meter-value')) {
									const ps = this.progressStyle(fmtVal);
									meter.style.width = ps.width;
									meter.style.backgroundColor = ps['background-color'];
									meter.style.visibility = ps.visibility;
								}
								textEl = td.firstChild;
							}
							// The first cell's <div> also holds the row's status icon,
							// which rewriting the value would discard along with it.
							const iconEl = textEl.querySelector ? textEl.querySelector(':scope > .stable-icon') : null;
							if (iconEl) iconEl.remove();
							this._setCellTextEl(textEl, this.colsdata[c].type, fmtVal);
							if (iconEl) textEl.insertBefore(iconEl, textEl.firstChild);
							// The rows are built once and updated in place from here
							// on, so a tooltip set only in createRow would freeze at
							// whatever the message was when the row first appeared.
							if (this.colsdata[c].titled) {
								if (fmtVal) td.setAttribute("title", fmtVal);
								else td.removeAttribute("title");
							}
						}
					}
				}
				// update icon
				if ('icon' in marks) {
					const icon = dataRow.icon;
					const td = tr.cells[0];
					const div = td ? td.querySelector("div") : null;
					if (td) td._lastIcon = undefined;
					if (div) {
						const oldIcon = div.querySelector("span.stable-icon");
						if (oldIcon) oldIcon.remove();
						if (icon !== null) {
							const iconEl = this._createIconEl(icon);
							if (iconEl) {
								if (typeof iconEl === "string")
									div.insertAdjacentHTML("afterbegin", iconEl);
								else
									div.insertBefore(iconEl, div.firstChild);
							}
						}
					}
				}
			}
		}
	}

	const pRowsEntries = p.prows ? Object.entries(p.prows) : null;
	const needsRefresh = Boolean(p.rowsChanged || (pRowsEntries && pRowsEntries.length));
	let needsSort = Boolean(p.clear || p.needsSort || (pRowsEntries && pRowsEntries.some(([_, sort]) => sort)));
	if (!needsSort && (p.dirtyCols || dirtyRows)) {
		const sortCol1 = this.getColById(this.sortId);
		const sortCol2 = this.getColById(this.sortId2);
		if (p.dirtyCols && ((sortCol1 >= 0 && (sortCol1 in p.dirtyCols)) || (sortCol2 >= 0 && (sortCol2 in p.dirtyCols)))) {
			needsSort = true;
		} else if (dirtyRows) {
			for (const row in dirtyRows) {
				const colMarks = dirtyRows[row].col;
				if (colMarks && ((sortCol1 >= 0 && (sortCol1 in colMarks)) || (sortCol2 >= 0 && (sortCol2 in colMarks)))) {
					needsSort = true;
					break;
				}
			}
		}
	}
	const onlyNeedsScroll = p.scroll && !needsSort && !needsRefresh;
	const wantsCustomRefresh = p.resizeHeight || onlyNeedsScroll;
	const sortRefreshed = !this.noSort && needsSort && /* Sort returns 0 on success */ !this.Sort();

	if (wantsCustomRefresh) {
		this.refreshRows(p.resizeHeight, onlyNeedsScroll);
	} else if (needsRefresh && !sortRefreshed) {
		this.refreshRows();
	} else if (p.dirtySelection && !needsRefresh) {
		this.refreshSelection();
	}

	if (p.scroll)
	{
		if (this.isScrolling)
		{
			this.setBodyState("hidden");
			this.scrollPos();
		}
		else
		{
			this.setBodyState("visible");
			this.scp.style.display = "none";
		}
	}
}



dxSTable.prototype.syncDOMAsync = function()
{
	const syncer = this.syncDOMHandlers;
	const th = syncer.throttle;
	const dh = syncer.debounce;
	if (syncer.lazy && !this.pendingSync.scroll)
	{
		if (th.timeoutId === 0)
		{
			th.timeoutId = setTimeout(() => {
				th.timeoutId = 0;
				if (syncer.reqAFrameId === 0) {
					syncer.reqAFrameId = window.requestAnimationFrame(() => {
						syncer.reqAFrameId = 0;
						this.syncDOM();
					});
				}
			}, th.delayMs);
		}
		return;
	}
	const stop = (handler) =>
	{
		if (handler.timeoutId !== 0)
		{
			clearTimeout(handler.timeoutId);
			handler.timeoutId = 0;
		}
	};
	const reqAFrame = () =>
	{
		stop(th);
		stop(dh);
		dh.startTime = -1;
		if (syncer.reqAFrameId === 0)
		{
			syncer.reqAFrameId = window.requestAnimationFrame(() => {
				syncer.reqAFrameId = 0;
				this.syncDOM();
			});
		}
	};
	const start = (handler, func, delayMs) =>
	{
		handler.timeoutId = setTimeout(() => {
			handler.timeoutId = 0;
			func();
		}, delayMs);
	};
	if (this.pendingSync.scroll)
	{
		// immediately react to user scroll
		reqAFrame();
	}
	else
	{
		// debounce other DOM updates
		// if not lazy we immediately react to the first event
		if (!syncer.lazy && dh.timeoutId === 0 && th.timeoutId === 0)
			reqAFrame();
		if (dh.timeoutId === 0)
		{
			// note that Date.now() is much faster than clearTimeout()/setTimeout()
			const updateDebounce = () =>
			{
				if (dh.startTime !== -1)
				{
					const remainingMs = dh.delayMs - (Date.now() - dh.startTime);
					if (remainingMs > 0)
						start(dh, updateDebounce, remainingMs);
					else
						reqAFrame()
				}
			};
			dh.startTime = Date.now();
			updateDebounce();
		}
		if (th.timeoutId === 0)
		{
			// run throttled DOM update in case debounce takes too long to settle
			start(th, reqAFrame, th.delayMs);
		}
	}
	// update debounce startTime
	if (dh.startTime !== -1)
		dh.startTime = Date.now();
}

dxSTable.prototype.setLazy = function(lazy)
{
	this.syncDOMHandlers.lazy = Boolean(lazy);
	if (!this.syncDOMHandlers.lazy && Object.keys(this.pendingSync).length > 0)
		this.syncDOMAsync();
}

dxSTable.prototype.getIcon = function(row)
{
	return(this.rowdata[row].icon);
}

dxSTable.prototype.setIcon = function(row, icon)
{
	const dataRow = this.rowdata[row];
	const oldIconIsImg = Boolean(dataRow.icon?.src);
	const newIconIsImg = Boolean(icon?.src);
	if(newIconIsImg != oldIconIsImg ||
		(newIconIsImg && dataRow.icon.src !== icon.src) ||
		(!oldIconIsImg && dataRow.icon !== icon))
	{
		dataRow.icon = icon;
		this.markRowDirty(row, 'icon');
		return(true);
	}
	return(false);
}

dxSTable.prototype.setAttr = function(row, attr)
{
	// set attribute of row
	if (!attr) return false;
	const dataRow = this.rowdata[row];
	if (!dataRow) return false;
	let hasAny = false;
	let changed = false;
	for (const name in attr) {
		hasAny = true;
		if (dataRow[name] !== attr[name]) {
			changed = true;
			break;
		}
	}
	if (!hasAny || !changed)
		return false;
	dataRow.attr = dataRow.attr ?? {};
	// attributes are only removed if val === undefined
	for (const name in dataRow.attr)
		if ((name in attr) && attr[name] === undefined)
			delete dataRow.attr[name];
	for (const name in attr)
	{
		const value = attr[name];
		const removed = value === undefined;
		if (!removed)
			dataRow.attr[name] = String(value);
		this.markRowDirty(row, removed ? 'attrRemove' : 'attrSet', name);
	}
	return true;
}

dxSTable.prototype.getAttr = function(row, attrName)
{
	return(this.rowdata[row]?.attr ? this.rowdata[row].attr[attrName] : null);
}

dxSTable.prototype.resize = function(w, h)
{
	this._cachedBodyH = 0;
	this.pendingSync.resizeWidth = w;
	this.pendingSync.resizeHeight = h;
	this.syncDOMAsync();
}

dxSTable.prototype.isColumnEnabled = function(i)
{
	return(this.colsdata[this.getColOrder(i)].enabled ? 1 : 0);
}

dxSTable.prototype.getColWidth = function(i)
{
	return(this.colsdata[this.getColOrder(i)].width);
}

dxSTable.prototype.getFirstSelected = function()
{
	var ret = null;
	for( var k in this.rowSel )
	{
		if( this.rowSel[k] )
		{
			ret = k;
			break;
		}
	}
	return(ret);
}

dxSTable.prototype.scrollTo = function(value)
{
	this.pendingSync.scrollTo = value;
	this.syncDOMAsync();
	return 0;
}

// getter functions
Object.defineProperties(dxSTable.prototype, {
	TR_HEIGHT: {get: function() {
		if (this._trHeight > 0) return this._trHeight;
		// The shortest drawn row, not the first one: a row can be taller than
		// the rest (a name drawn in a fallback font with a taller line box),
		// and the pads are this height times every row above and below the
		// window, so it must not change with whichever row is at the top.
		const tbodyEl = this._tBodyEl || this.tBody[0];
		let h = 0;
		for (let tr = tbodyEl && tbodyEl.firstElementChild; tr; tr = tr.nextElementSibling) {
			const trH = tr.offsetHeight;
			if (trH > 0 && (h === 0 || trH < h)) h = trH;
		}
		if (h > 0) {
			this._trHeight = h;
			return h;
		}
		return 19;
	}},
	rows: {get: function() {return this._rowCount !== undefined ? this._rowCount : Object.keys(this.rowdata).length;}},
	cols: {get: function() {return this.colsdata.length;}},
	dBody: {get: function() {return this._dBody || this.dCont.find(".stable-body")[0];}},
	tHeadRow: {get: function() {return this._tHeadRow || this.dCont.find("thead tr").first();}},
	tHeadCols: {get: function() {return this._tHeadCols || this.tHeadRow[0].getElementsByTagName("td");}},
	tpad: {get: function() {return this._tpad || this.dCont.find(".stable-virtpad").first().find("tr");}},
	tBody: {get: function() {return this._tBody || this.dCont.find("table tbody:not(.stable-virtpad)");}},
	tBodyCols: {get: function() {return this._tBodyCols || this.dCont.find("colgroup")[0].getElementsByTagName("col");}},
	bpad: {get: function() {return this._bpad || this.dCont.find(".stable-virtpad").last().find("tr");}},
	scp: {get: function() {return this._scp || this.dCont.find(".stable-scrollpos")[0];}},
	colReszObj: {get: function() {return this._colReszObj || this.dCont.find(".stable-resize-header");}},
	rowCover: {get: function() {return this._rowCover || this.dCont.find(".rowcover");}},
	obj: {get: function() {return this._obj || this.dCont.find(".stable-move-header");}},
	sepobj: {get: function() {return this._sepobj || this.dCont.find(".stable-separator-header");}},
});
