/*
 * The options window controller
 */

const theOptionsWindow = {
	handlerTypes: {
		// bootstrap list group events
		// ref: https://getbootstrap.com/docs/5.3/components/list-group/#events
		beforeShow: "show.bs.tab",
		afterShow: "shown.bs.tab",
		beforeHide: "hide.bs.tab",
		afterHide: "hidden.bs.tab",
	},
	currentPage: {get: function() {return $("#stg_c .tab-pane.active").attr("id");}},
	init: function() {
		// initialize options window with default option pages
		const e = escapeHTML;
		const stgGlHtml = `<div id="st_gl" class="stg_con"><fieldset><legend>${e(theUILang.User_Interface)}</legend><div class="row">` +
			[
				['webui.confirm_when_deleting', theUILang.Confirm_del_torr],
				['webui.alternate_color', theUILang.Alt_list_bckgnd],
				['webui.compact_rows', theUILang.Compact_rows],
				['webui.ignore_timeouts', theUILang.dontShowTimeouts],
				['webui.fullrows', theUILang.fullTableRender],
				['webui.no_delaying_draw', theUILang.showScrollTables],
				['webui.log_autoswitch', theUILang.logAutoSwitch],
				['webui.register_magnet', theUILang.registerMagnet],
				['webui.show_cats', theUILang.Show_cat_start],
				['webui.show_dets', theUILang.Show_det_start],
				['webui.open_tegs.keep', theUILang.KeepSearches],
				['webui.selected_tab.keep', theUILang.KeepSelectedTab],
				['webui.selected_labels.keep', theUILang.KeepSelectedLabels],
				['webui.effects', theUILang.UIEffects],
				['webui.speedintitle', theUILang.showSpeedInTitle],
				['webui.normalize_torrent_name', theUILang.normalizeTorrentName],
			].map(([id, label]) => `<div class="col-md-6"><input type="checkbox" id="${id}"><label for="${id}">${e(label)}</label></div>`).join('') +
			`<div class="w-100"></div>` +
			[
				["webui.update_interval", theUILang.Update_GUI_every + ": ", theUILang.ms, 3000],
				["webui.reqtimeout", theUILang.ReqTimeout + ": ", theUILang.ms, 5000],
			].map(([id, prefix, suffix, value]) =>
				`<div class="col-md-6"><label for="${id}">${e(prefix)}</label></div>` +
				`<div class="col-9 col-md-5"><input type="number" id="${id}" value="${value}" min="0" class="flex-grow-1"></div>` +
				`<div class="col-3 col-md-1"><span>${e(suffix)}</span></div>`
			).join('') +
			`<div class="col-md-6"><label for="webui.speedgraph.max_seconds">${e(theUILang.speedGraphDuration + ": ")}</label></div>` +
			`<div class="col-md-6"><select id="webui.speedgraph.max_seconds" class="flex-grow-1">` +
			Object.entries(theUILang.speedGraphDurationOptions).map(([value, text]) => `<option value="${e(value)}">${e(text)}</option>`).join('') +
			`</select></div>` +
			`<div class="col-md-6"><label for="webui.retry_on_error">${e(theUILang.retryOnErrorTitle + ": ")}</label></div>` +
			`<div class="col-md-6"><select id="webui.retry_on_error">` +
			Object.entries(theUILang.retryOnErrorList).map(([index, text]) => `<option value="${e(index)}">${e(text)}</option>`).join('') +
			`</select></div>` +
			`<div class="col-6 col-md-3"><label for="webui.lang">${e(theUILang.mnu_lang + ": ")}</label></div>` +
			`<div class="col-6 col-md-3"><select id="webui.lang">` +
			Object.entries(AvailableLanguages).map(([code, language]) => `<option value="${e(code)}">${e(language)}</option>`).join('') +
			`</select></div></div></fieldset>` +
			`<fieldset><legend>${e(theUILang.speedList)}</legend><div class="row">` +
			[["webui.speedlistul", theUILang.UL], ["webui.speedlistdl", theUILang.DL]].map(([id, text]) =>
				`<div class="col-md-2"><label for="${id}">${e(text + ": ")}</label></div>` +
				`<div class="col-md-10"><input type="text" id="${id}" maxlength="128" class="speedEdit"></div>`
			).join('') +
			`</div></fieldset></div>`;

		const stgDlHtml = `<div id="st_dl" class="stg_con"><fieldset><legend>${e(theUILang.Bandwidth_sett)}</legend>` +
			[
				[theUILang.Number_ul_slots, "max_uploads"],
				[theUILang.Number_Peers_min, "min_peers"],
				[theUILang.Number_Peers_max, "max_peers"],
				[theUILang.Number_Peers_For_Seeds_min, "min_peers_seed"],
				[theUILang.Number_Peers_For_Seeds_max, "max_peers_seed"],
				[theUILang.Tracker_Numwant, "tracker_numwant"],
			].map(([label, id]) =>
				`<div class="row"><div class="col-md-6"><label for="${id}">${e(label + ": ")}</label></div>` +
				`<div class="col-md-6"><input type="text" id="${id}" maxlength="6"></div></div>`
			).join('') +
			`</fieldset><fieldset><legend>${e(theUILang.Other_sett)}</legend>` +
			`<div class="row"><div class="col-md-6"><input type="checkbox" id="check_hash"><label for="check_hash">${e(theUILang.Check_hash)}</label></div></div>` +
			`<div class="row"><div class="col-md-6"><label for="directory">${e(theUILang.Directory_For_Dl + ": ")}</label></div>` +
			`<div class="col-md-6"><input type="text" id="directory" maxlength="100"></div></div></fieldset></div>`;

		const stgConHtml = `<div id="st_con" class="stg_con"><fieldset><legend>${e(theUILang.Listening_Port)}</legend><div class="row">` +
			`<div class="col-md-6"><input type="checkbox" id="port_open"><label for="port_open">${e(theUILang.Enable_port_open)}</label></div>` +
			`<div class="col-md-6"><input type="checkbox" id="port_random"><label for="port_random" id="lbl_port_random">${e(theUILang.Rnd_port_torr_start)}</label></div>` +
			`<div class="col-md-6"><label for="port_range" id="lbl_port_range">${e(theUILang.Port_f_incom_conns + ": ")}</label></div>` +
			`<div class="col-md-6"><input type="text" id="port_range" maxlength="13"></div>` +
			`</div></fieldset><fieldset><legend>${e(theUILang.Bandwidth_Limiting)}</legend><div class="row">` +
			`<div class="col-md-8"><label for="upload_rate">${e(`${theUILang.Global_max_upl} (${theUILang.KB}/${theUILang.s}): [0: ${theUILang.unlimited}]`)}</label></div>` +
			`<div class="col-md-4"><input type="text" id="upload_rate" maxlength="6"></div>` +
			`<div class="col-md-8"><label for="download_rate">${e(`${theUILang.Glob_max_downl} (${theUILang.KB}/${theUILang.s}): [0: ${theUILang.unlimited}]`)}</label></div>` +
			`<div class="col-md-4"><input type="text" id="download_rate" maxlength="6"></div>` +
			`</div></fieldset><fieldset><legend>${e(theUILang.Other_Limiting)}</legend>` +
			[
				["max_uploads_global", theUILang.Number_ul_slots],
				["max_downloads_global", theUILang.Number_dl_slots],
				["max_memory_usage", theUILang.Glob_max_memory + " (" + theUILang.MB + ")"],
				["max_open_files", theUILang.Glob_max_files],
				["max_open_http", theUILang.Glob_max_http],
			].map(([id, label]) =>
				`<div class="row"><div class="col-md-8"><label for="${id}">${e(label + ": ")}</label></div>` +
				`<div class="col-md-4"><input type="number" id="${id}" class="num" maxlength="6"></div></div>`
			).join('') +
			`<div class="row" id="socket_alloc_budget_row" style="display: none;"><div class="col-md-12"><span id="socket_alloc_budget"></span></div></div>` +
			`</fieldset></div>`;

		const stgBtHtml = `<div id="st_bt" class="stg_con"><fieldset><legend>${e(theUILang.Add_bittor_featrs)}</legend><div class="row">` +
			`<div class="col-md-6"><input type="checkbox" id="dht"><label for="dht">${e(theUILang.En_DHT_ntw)}</label></div>` +
			`<div class="col-md-6"><input type="checkbox" id="peer_exchange"><label for="peer_exchange">${e(theUILang.Peer_exch)}</label></div>` +
			`<div class="col-md-6"><label id="lbl_dht_port" for="dht_port" class="disabled">${e(theUILang.dht_port + ": ")}</label></div>` +
			`<div class="col-md-6"><input type="text" id="dht_port" maxlength="6" disabled></div>` +
			`<div class="col-md-6"><label id="lbl_ip" for="ip">${e(theUILang.Ip_report_track + ": ")}</label></div>` +
			`<div class="col-md-6"><input type="text" id="ip"></div>` +
			`</div></fieldset></div>`;

		const stgFmtHtml = `<div id="st_fmt" class="stg_con"><fieldset><legend>${e(theUILang.Format)}</legend><div class="row">` +
			`<div class="col-md-6"><label for="webui.dateformat" class="flex-shrink-0">${e(theUILang.DateFormat + ": ")}</label>` +
			`<select id="webui.dateformat" class="flex-shrink-1"><option value="0">31.12.2011</option><option value="1">2011-12-31</option><option value="2">12/31/2011</option></select></div>` +
			[
				['webui.show_viewlabelsize', theUILang.showViewLabelSize],
				['webui.show_statelabelsize', theUILang.showStateLabelSize],
				['webui.show_labelsize', theUILang.showLabelSize],
				['webui.show_searchlabelsize', theUILang.showSearchLabelSize],
				['webui.labelsize_rightalign', theUILang.labelSizeRightAlign],
				['webui.show_label_path_tree', theUILang.showCustomLabelTree],
				['webui.show_empty_path_labels', theUILang.showEmptyPathLabel],
				['webui.show_label_text_overflow', theUILang.showLabelTextOverflow],
				['webui.show_open_status', theUILang.showOpenStatus],
				['webui.show_view_panel', theUILang.showViewPanel],
			].map(([id, label]) =>
				`<div class="col-md-6"><input type="checkbox" id="${id}" checked="checked"><label for="${id}" id="lbl_${id}">${e(label)}</label></div>`
			).join('') +
			`</div></fieldset><fieldset><legend>${e(theUILang.DecimalPlacesSizes)}</legend>` +
			`<div id="decimalDigitEdit" class="row"><div class="col-12 overflow-x-auto"><table><thead><tr>` +
			["", "Default", "KB", "MB", "GB", "TB", "PB"].map(unit => `<th>${e(theUILang[unit] ?? "")}</th>`).join('') +
			`</tr></thead><tbody>` +
			Object.entries({
				catlist: theUILang.CatListSizeDecimalPlaces,
				table: theUILang.TableSizeDecimalPlaces,
				details: theUILang.DetailsSizeDecimalPlaces,
				other: theUILang.OtherSizeDecimalPlaces,
			}).map(([context, name]) =>
				`<tr><td>${e(name + ": ")}</td>` +
				["default", "kb", "mb", "gb", "tb", "pb"].map(unit =>
					`<td><input type="number" id="webui.size_decimal_places.${context}.${unit}" maxlength="1" min="0"></td>`
				).join('') + `</tr>`
			).join('') +
			`</tbody></table></div></div></fieldset></div>`;

		const stgAoHtml = `<div id="st_ao" class="stg_con"><fieldset><legend>${e(theUILang.Advanced)}</legend><div id="st_ao_h" class="row">` +
			[
				["hash_interval", 20], ["hash_max_tries", 5], ["hash_read_ahead", 20],
				["http_cacert", 100], ["http_capath", 100],
				["max_downloads_div", 5], ["max_uploads_div", 5], ["max_file_size", 20],
			].map(([id, maxlength]) =>
				`<div class="col-md-6"><label for="${id}">${id}</label></div>` +
				`<div class="col-md-6"><input type="text" id="${id}" maxlength="${maxlength}"></div>`
			).join('') +
			`<div class="col-md-6"><label for="preload_type">preload_type</label></div>` +
			`<div class="col-md-6"><select id="preload_type"><option value="0">off</option><option value="1">madvise</option><option value="2">direct paging</option></select></div>` +
			[
				["preload_min_size", 20], ["preload_required_rate", 20],
				["receive_buffer_size", 20], ["send_buffer_size", 20],
				["safe_sync"], ["timeout_safe_sync", 20], ["timeout_sync", 20], ["scgi_dont_route"],
				["session", 100], ["session_lock"], ["session_on_completion"],
				["split_file_size", 20], ["split_suffix", 100], ["use_udp_trackers"],
				["http_proxy", 100], ["proxy_address", 100], ["bind", 100],
			].map(([id, maxlength]) => maxlength
				? `<div class="col-md-6"><label for="${id}">${id}</label></div><div class="col-md-6"><input type="text" id="${id}" maxlength="${maxlength}"></div>`
				: `<div class="col-12"><input type="checkbox" id="${id}"><label for="${id}">${id}</label></div>`
			).join('') +
			`</div></fieldset></div>`;

		const stgDevHtml = `<div id="st_dev" class="stg_con"><fieldset><legend>${e(theUILang.Developers)}</legend><div id="st_dev_h" class="row">` +
			[
				['webui.side_panel_min_width', theUILang.sidePanelMinWidth, theUILang.Pixel],
				['webui.side_panel_max_width_percent', theUILang.sidePanelMaxWidthPercent, "%"],
				['webui.list_table_min_height', theUILang.listTableMinHeight, theUILang.Pixel],
			].map(([id, label, unit]) =>
				`<div class="col-12 col-md-6"><label for="${id}">${e(label)}</label></div>` +
				`<div class="col-10 col-md-5"><input type="text" id="${id}"></div>` +
				`<div class="col-2 col-md-1"><span>${e(unit)}</span></div>`
			).join('') +
			`</div></fieldset></div>`;

		const pages = [
			["st_gl", stgGlHtml, theUILang.General],
			["st_dl", stgDlHtml, theUILang.Downloads],
			["st_con", stgConHtml, theUILang.Connection],
			["st_bt", stgBtHtml, theUILang.BitTorrent],
			["st_fmt", stgFmtHtml, theUILang.Format],
			["st_ao", stgAoHtml, theUILang.Advanced],
			["st_dev", stgDevHtml, theUILang.Developers],
		];

		const tpl = document.createElement("template");
		tpl.innerHTML = pages.map(([, html]) => html).join('');
		const els = Array.from(tpl.content.children);
		for (let i = 0; i < pages.length; i++) {
			this.attachPage(els[i], pages[i][2]);
		}
		$("#port_open").on("click", (ev) => linked(ev.target, 0, ['port_range', 'port_random']));
		$("#dht").on("change", (ev) => linked(ev.target, 0, ['dht_port']));
		$("#mnu_st_gl").addClass("active").attr("aria-selected", "true");
		$("#st_gl").addClass("show active");
	},
	attachPage: function(dlg, name) {
		if (dlg.id && document.getElementById(dlg.id)) return;
		// append to navigation panel
		$("#stg_c").find(".list-group").append(
			$("<a>")
				.attr({id: `mnu_${dlg.id}`, href: `#${dlg.id}`, "data-bs-toggle":"list", role:"tab", "aria-controls":dlg.id})
				.addClass("list-group-item list-group-item-action")
				.text(name),
		);
		// append to settings page
		$("#stg_c").find("#st_btns").before(
			$(dlg).attr({role:"tabpanel", "aria-labelledby":`mnu_${dlg.id}`}).addClass("stg_con tab-pane fade"),
		);
	},
	removePage: function(id) {
		$("#stg_c").find(`#${id}, #mnu_${id}`).remove();
	},
	goToPage: function(id) {
		if (typeof bootstrap !== "undefined" && bootstrap.Tab) {
			bootstrap.Tab.getOrCreateInstance(`#mnu_${id}`).show();
		} else {
			$("#stg_c .list-group-item.active").removeClass("active").removeAttr("aria-selected");
			$("#stg_c .tab-pane.active").removeClass("show active");
			$(`#mnu_${id}`).addClass("active").attr("aria-selected", "true");
			$(`#${id}`).addClass("show active");
		}
	},
	addHandler: function(id, type, callback) {
		const event = this.handlerTypes[type];
		if (event) {
			document.getElementById(id).addEventListener(event, callback);
		}
	},
	removeHandler: function(id, type, callback) {
		const event = this.handlerTypes[type];
		if (event) {
			document.getElementById(id).removeEventListener(event, callback);
		}
	},
}
