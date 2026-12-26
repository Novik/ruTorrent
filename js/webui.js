/*
 *      Main object.
 *
 */

var theWebUI = {
	version: "5.3.30",
	tables: {
		trt: {
			obj: new dxSTable(),
			columns: [
				{ text: theUILang.Name, 		width: "200px", id: "name",		type: TYPE_STRING },
				{ text: theUILang.Status, 		width: "100px",	id: "status",		type: TYPE_STRING },
				{ text: theUILang.Size, 		width: "70px",	id: "size", 		type: TYPE_NUMBER },
				{ text: theUILang.Done, 		width: "100px",	id: "done",		type: TYPE_PROGRESS },
				{ text: theUILang.Downloaded, 		width: "100px",	id: "downloaded",	type: TYPE_NUMBER },
				{ text: theUILang.Uploaded, 		width: "100px",	id: "uploaded",		type: TYPE_NUMBER },
				{ text: theUILang.Ratio, 		width: "60px",	id: "ratio",		type: TYPE_NUMBER },
				{ text: theUILang.DL, 			width: "70px", 	id: "dl",		type: TYPE_NUMBER },
				{ text: theUILang.UL, 			width: "70px", 	id: "ul",		type: TYPE_NUMBER },
				{ text: theUILang.ETA, 			width: "60px", 	id: "eta",		type: TYPE_NUMBER },
				{ text: theUILang.Label, 		width: "60px", 	id: "label",		type: TYPE_STRING },
				{ text: theUILang.Peers, 		width: "60px", 	id: "peers",		type: TYPE_PEERS,	"align" : ALIGN_RIGHT},
				{ text: theUILang.Seeds, 		width: "60px", 	id: "seeds",		type: TYPE_SEEDS,	"align" : ALIGN_RIGHT},
				{ text: theUILang.Priority, 		width: "80px", 	id: "priority",		type: TYPE_NUMBER },
				{ text: theUILang.Created_on,		width: "110px", id: "created",		type: TYPE_NUMBER },
				{ text: theUILang.Remaining, 		width: "90px", 	id: "remaining",	type: TYPE_NUMBER },
				// titled: a save path is routinely wider than the column, and it
				// is the value a user most often needs to read in full.
				{ text: theUILang.Save_path,		width: "200px", id: "save_path",	type: TYPE_STRING, titled: true }
			],
			container:	"List",
			format:		theFormatter.torrents,
			ondelete:	function() { theWebUI.removeTorrent(); },
			onselect:	function(e,id) { theWebUI.trtSelect(e,id) },
			ondblclick:	function(obj) { theWebUI.showDetails(obj.id); return false; },
		},
		fls: {
			obj: new dxSTable(),
			columns: [
				{ text: theUILang.Name, 		width: "200px",	id: "name",		type: TYPE_STRING },
				{ text: theUILang.Size, 		width: "70px", 	id: "size",		type: TYPE_NUMBER,	"align" : ALIGN_RIGHT},
				{ text: theUILang.Done, 		width: "100px", id: "done",		type: TYPE_NUMBER },
				{ text: "%", 				width: "100px",	id: "percent",		type: TYPE_PROGRESS },
				{ text: theUILang.Priority, 		width: "80px", 	id: "priority",		type: TYPE_NUMBER }
			],
			container:	"FileList",
			format:		theFormatter.files,
			onselect:	function(e,id) { theWebUI.flsSelect(e,id) },
			ondblclick:	function(obj) {
				if (!theWebUI.settings["webui.fls.view"] && (theWebUI.dID!="")) {
					var lnk = this.getAttr(obj.id, "link");
					if(lnk!=null) {
						theWebUI.dirs[theWebUI.dID].setDirectory(lnk);
						this.clearRows();
						theWebUI.redrawFiles(theWebUI.dID);
					}
				}
				return false;
			}
		},
		trk: {
			obj: new dxSTable(),
			columns: [
				{ text: theUILang.Name,			width: "200px", id: "name",		type: TYPE_STRING },
				{ text: theUILang.Type, 		width: "60px", 	id: "type",		type: TYPE_STRING, 	"align" : ALIGN_RIGHT},
				{ text: theUILang.Enabled, 		width: "60px", 	id: "enabled",		type: TYPE_STRING, 	"align" : ALIGN_RIGHT},
				{ text: theUILang.Group, 		width: "60px", 	id: "group",		type: TYPE_NUMBER },
				{ text: theUILang.Seeds, 		width: "60px", 	id: "seeds",		type: TYPE_NUMBER },
				{ text: theUILang.Peers, 		width: "60px", 	id: "peers",		type: TYPE_NUMBER },
				{ text: theUILang.scrapeDownloaded,	width: "80px", 	id: "downloaded",	type: TYPE_NUMBER },
				{ text: theUILang.scrapeUpdate,		width: "85px", 	id: "last",		type: TYPE_NUMBER },
				{ text: theUILang.trkInterval,		width: "80px", 	id: "interval",		type: TYPE_NUMBER },
				{ text: theUILang.trkPrivate, 		width: "60px", 	id: "private",		type: TYPE_STRING, 	"align" : ALIGN_RIGHT},
				{ text: theUILang.Status,		width: "160px",	id: "status",		type: TYPE_STRING,	titled: true }
			],
			container:	"TrackerList",
			format:		theFormatter.trackers,
			onselect:	function(e,id) { theWebUI.trkSelect(e,id) }
		},
		prs: {
			obj: new dxSTable(),
			columns: [
				{ text: theUILang.Address,		width: "100px", id: "name",		type: TYPE_STRING },
				{ text: theUILang.ClientVersion,	width: "120px", id: "version",		type: TYPE_STRING },
				{ text: theUILang.Flags, 		width: "60px", 	id: "flags",		type: TYPE_STRING, 	"align" : ALIGN_RIGHT},
				{ text: theUILang.Done, 		width: "100px", id: "done",		type: TYPE_PROGRESS },
				{ text: theUILang.Downloaded, 		width: "100px", id: "downloaded",	type: TYPE_NUMBER },
				{ text: theUILang.Uploaded, 		width: "100px", id: "uploaded",		type: TYPE_NUMBER },
				{ text: theUILang.DL, 			width: "70px", 	id: "dl",		type: TYPE_NUMBER },
				{ text: theUILang.UL, 			width: "70px", 	id: "ul",		type: TYPE_NUMBER },
				{ text: theUILang.PeerDL, 		width: "70px", 	id: "peerdl",		type: TYPE_NUMBER },
				{ text: theUILang.PeerDownloaded, 	width: "100px", id: "peerdownloaded",	type: TYPE_NUMBER }
			],
			container:	"PeerList",
			format:		theFormatter.peers,
			onselect:	function(e,id) { theWebUI.prsSelect(e,id) },
			ondblclick:	function(obj) {
				const queryUrl = theWebUI.getPeerIpQueryUrl(obj.id);
				if (queryUrl !== '#')
					openInNewTab(queryUrl);
				return false;
			}
		},
		plg: {
			obj: new dxSTable(),
			columns: [
				{ text: theUILang.plgName,		width: "150px", id: "name",		type: TYPE_STRING },
				{ text: theUILang.plgVersion,		width: "60px",	id: "version",		type: TYPE_NUMBER },
				{ text: theUILang.plgStatus, 		width: "80px", 	id: "status",		type: TYPE_STRING, 	"align" : ALIGN_RIGHT},
				{ text: theUILang.plgLaunch,		width: "80px", 	id: "launch",		type: TYPE_STRING, 	"align" : ALIGN_RIGHT},
				{ text: theUILang.plgAuthor,		width: "80px", 	id: "author",		type: TYPE_STRING },
				{ text: theUILang.plgDescr,		width: "500px",	id: "descr",		type: TYPE_STRING }
			],
			container:	"PluginList",
			format:		theFormatter.plugins,
			onselect:	function(e,id) { theWebUI.plgSelect(e,id) },
		}
	},
	settings: {
		"webui.fls.view":		0,
		"webui.show_cats":		1,
		"webui.show_dets":		1,
		"webui.needmessage":		1,
		"webui.reqtimeout":		10000,
		"webui.confirm_when_deleting":	1,
		"webui.alternate_color":	0,
		"webui.compact_rows":		0,
		"webui.side_panel_min_width": 	200,
		"webui.side_panel_max_width_percent": 35,
		"webui.list_table_min_height": 	300,
		"webui.update_interval":	2500,
		"webui.hsplit":			0.88,
		"webui.vsplit":			0.5,
		"webui.effects":		0,
		"webui.fullrows":		0,
		"webui.no_delaying_draw":	1,
		"webui.search":			-1,
		"webui.speedlistdl":		"128,512,1024,2048,3072,4096,5120,6144,7168,8192,9216,10240",
		"webui.speedlistul":		"128,512,1024,2048,3072,4096,5120,6144,7168,8192,9216,10240",
		"webui.ignore_timeouts":	0,
		"webui.retry_on_error":		120,
		"webui.category_panels":	['pview', 'pstate', 'plabel', 'flabel', 'ptrackers', 'prss'],
		"webui.closed_panels":		{},
		"webui.open_tegs.last": [],
		"webui.open_tegs.keep": 0,
		"webui.selected_labels.last": {},
		"webui.selected_labels.keep": 0,
		"webui.selected_labels.views": [],
		"webui.selected_tab.last": {},
		"webui.selected_tab.keep": 0,
		"webui.timeformat":		0,
		"webui.dateformat":		0,
		"webui.speedintitle":		0,
		"webui.normalize_torrent_name":	0,
		"webui.speedgraph.max_seconds": 600,
		"webui.log_autoswitch":		1,
		"webui.labelsize_rightalign":		0,
		"webui.show_labelsize":		1,
		"webui.show_searchlabelsize":	0,
		"webui.show_statelabelsize":	0,
		"webui.show_viewlabelsize":		1,
		"webui.show_label_path_tree":	1,
		"webui.show_empty_path_labels":	0,
		"webui.show_label_text_overflow": 0,
		"webui.show_open_status":	1,
		"webui.show_view_panel": 1,
		"webui.register_magnet":	0,
		"webui.not_add_path":		0,
		"webui.torrents_start_stopped":	0,
		"webui.fast_resume":		0,
		"webui.randomize_hash":	0,
		...(() => {
			const defaults = {};
			const units = ['default', 'kb', 'mb', 'gb', 'tb', 'pb'];
			for(const [context, udef] of Object.entries({
				catlist: [2, 0,1,1], table: [2], details: [2], other: [1]
			})) {
				for (let u = 0; u < units.length; u++) {
					defaults['webui.size_decimal_places.' + context + '.' + units[u]] = udef[u] == null ? '' : udef[u].toString();
				}
			}
			return defaults;
		})(),
	},
	showFlags: 0,
	total: {
		rateDL: 	0,
		rateUL: 	0,
		speedDL: 	0,
		speedUL: 	0,
		DL: 		0,
		UL: 		0
	},
	stopen: {
		http: 	-1,
		sock: 	-1,
		fd: 	-1,
	},
	sTimer: 	null,
	updTimer: 	null,
	configured:	false,
	jsonLoaded:	false,
	pluginsLoaded: false,
	firstLoad:	true,
	interval:	-1,
	torrents:	{},
	files:		{},
	dirs:		{},
	trackers:	{},
	trackerRequest: null,
	props:		{},
	peers:		{},
	dID:		"",
	pID:		"",
	speedGraph:	new rSpeedGraph(),
	url:		window.location.href.substr(0,window.location.href.lastIndexOf("/")+1),
	timer:		new Timer(),
	activeView:	null,
	delmode:	"remove",
	deltaTime:	0,
	serverDeltaTime:0,
	taskAddTorrents: null,
	categoryList: null,
	taskAddTorrentsAnimateHandleId: 0,

//
// init
//

	init: function() {
		log(theUILang.webUIStarted);
		this.setStatusUpdate();
		if (browser.isOldIE)
			this.msg(theUILang.Doesnt_support);
		else {
			this.catchErrors(false);
			this.getUISettings();
			this.getPlugins();
		}
	},

	assignEvents: function() {
		window.addEventListener("resize", theWebUI.resize);
		window.addEventListener("orientationchange", theWebUI.resize);
		$(document).on("dragstart", function(e) { return false; } );
		$(document).on("selectstart", function(e) { return(e.fromTextCtrl); });
		$(document).on("contextmenu", function(e) {
			if (e.fromTextCtrl)
				theContextMenu.hide();
			else
				return false;
		});
		const keyEvent = function (e) {
			switch (e.which) {
				case 27: // Esc
				{
					if (theContextMenu.hide() || theDialogManager.hideTopmost())
						return(false);
					if ($$("query").value === "") {
						theWebUI.endSearch();
					} else {
						theWebUI.clearSearch();
					}
					break;
				}
				case 79: // ^O
   			{
					if (e.metaKey && !theDialogManager.isModalState()) {
						theWebUI.showAdd();
						return false;
					}
		   		break;
				}
				case 80: // ^P
				{
					if (e.metaKey && !theDialogManager.isModalState()) {
						theWebUI.showSettings();
						return false;
					}
					break;
				}
				case 70: // ^F
				{
					if (e.metaKey && !theDialogManager.isModalState()) {
						theWebUI.startSearch(e);
					}
					break;
				}
				case 112: // F1
				{
					if ((!browser.isOpera || !e.fromTextCtrl) && !theDialogManager.isModalState()) {
						theDialogManager.show(e.metaKey ? "dlgAbout" : "dlgHelp");
						return false;
					}
					break;
				}
				case 115: // F4
				{
					if (!browser.isOpera || !e.fromTextCtrl) {
						theWebUI.toggleMenu();
						return false;
					}
					break;
				}
				case 117: // F6
				{
					if (!browser.isOpera || !e.fromTextCtrl) {
						theWebUI.toggleDetails();
						return false;
					}
					break;
				}
				case 118: // F7
				{
					if (!browser.isOpera || !e.fromTextCtrl) {
						theWebUI.toggleCategories();
						return(false);
					}
					break;
				}
			}
		};
		$("#query").on("keydown", (e) => {
			if (e.keyCode === 13) {
				theSearchEngines.run()
			}
		});
		$("#clear_log").on("click", () => $("#clear_log").siblings().remove());

		$(document).on( browser.isOpera ? 'keypress' : 'keydown', keyEvent);
	},

	updateServerTime: function()
	{
		$('#servertime').text(theConverter.date( (new Date().getTime()-theWebUI.serverDeltaTime)/1000, true ));
	},

	getPlugins: function()
	{
		this.requestWithoutTimeout("?action=getplugins", [this.loadPlugins, this]);
	},

	// php/getplugins.php calls this when more than one enabled plugin declares
	// itself an RPC gateway: their names reach it as an array of strings.
	reportRPCGatewayConflict: function(names)
	{
		noty(theUILang.rpcGatewayConflict + " (" + names.join(", ") + ")", "error");
	},

	getUISettings: function()
	{
		const retryDelay = 1000;
		const maxRetries = 2;
		const requestSettings = (retriesLeft) => {
			this.requestWithoutTimeout("?action=getuisettings", [this.initSettings, this], true, (...args) => {
				if (retriesLeft > 0)
					window.setTimeout(() => requestSettings(retriesLeft - 1), retryDelay);
				else
					this.error(...args);
			});
		};
		requestSettings(maxRetries);
	},

	loadPlugins: function() {
		if (thePlugins.isInstalled("_getdir")) {
			new this.rDirBrowser("dir_edit");
		}
		correctContent();
		this.updateServerTime();
		window.setInterval( this.updateServerTime, 1000 );

		// Mark plugins as done loading. Initialize UI if JSON file is loaded
		this.pluginsLoaded = true;
		this.initFinish();
	},

	initFinish: function()
	{
		// Loading JSON settings and plugins are done in an asynchronous fashion
		// We must wait until both of these are completed before preceding
		// Otherwise, the WebUI and plugins will not initialize properly
		if (this.jsonLoaded && this.pluginsLoaded)
		{
			this.config();
			this.catchErrors(true);
			this.assignEvents();
			this.resize();
			this.update();
		}
	},

	createSpeedGraph: function()
	{
		const speedTab = $("#Speed");
		if (speedTab.length)
			this.speedGraph.create(speedTab);
	},

	config: function() {
		$.each(this.tables, function(ndx,table) {
			var width = theWebUI.settings["webui."+ndx+".colwidth"];
			var enabled = theWebUI.settings["webui."+ndx+".colenabled"];
			$.each(table.columns, function(i,col) {
				if(width && i<width.length && width[i]>4)
					col.width = width[i];
				if(enabled && i<enabled.length)
					col.enabled = enabled[i];
			});
			table.obj.format = table.format;
			table.obj.onresize = theWebUI.save;
			table.obj.onmove = theWebUI.save;
			table.obj.ondblclick = table.ondblclick;
			table.obj.onselect = table.onselect;
			table.obj.ondelete = table.ondelete;
			table.obj.maxRows = iv(theWebUI.settings["webui.fullrows"]);
			table.obj.noDelayingDraw = iv(theWebUI.settings["webui.no_delaying_draw"]);
			if($type(theWebUI.settings["webui."+ndx+".sindex"]))
				table.obj.sortId = theWebUI.settings["webui."+ndx+".sindex"];
			if($type(theWebUI.settings["webui."+ndx+".rev"]))
				table.obj.reverse = iv(theWebUI.settings["webui."+ndx+".rev"]);
			if($type(theWebUI.settings["webui."+ndx+".sindex2"]))
				table.obj.sortId2 = theWebUI.settings["webui."+ndx+".sindex2"];
			if($type(theWebUI.settings["webui."+ndx+".rev2"]))
				table.obj.secRev = iv(theWebUI.settings["webui."+ndx+".rev2"]);
			if($type(theWebUI.settings["webui."+ndx+".colorder"]))
				table.obj.colOrder = theWebUI.settings["webui."+ndx+".colorder"];
			table.obj.onsort = function() {
				if (
					((this.sortId || "") != (theWebUI.settings["webui."+this.prefix+".sindex"] || "")) ||
					(iv(this.reverse) != iv(theWebUI.settings["webui."+this.prefix+".rev"])) ||
					((this.sortId2 || "") != (theWebUI.settings["webui."+this.prefix+".sindex2"] || "")) ||
					(iv(this.secRev) != iv(theWebUI.settings["webui."+this.prefix+".rev2"]))
				)
					theWebUI.save();
			}
		});
		var table = this.getTable("fls");
		table.oldGetSortFunc = table.getSortFunc;
		table.getSortFunc = function(id, reverse, valMapping)
		{
			const oldSorter = this.oldGetSortFunc(id, reverse, valMapping);
			const dID = theWebUI.dID;
			let sorter = oldSorter;
			if(!theWebUI.settings["webui.fls.view"] && dID && this.sortId === id)
			{
				const dir = theWebUI.dirs[dID];
				if (dir && dir.dirs) {
					// sort dir and links to top
					const curDir = dir.dirs[dir.current];
					const fixedDirPos = (a,b) => (a.data.name=="..") || ((a.link!=null) && (b.link==null))
					const dirSort = (x,y) => {
						const [a,b] = [curDir[x], curDir[y]]
						return fixedDirPos(a,b) ? -1 : (fixedDirPos(b,a) ? 1 : 0);
					};
					sorter = (x,y) => dirSort(x,y) || oldSorter(x,y)
				}
			}
			return sorter;
		}
		this.createSpeedGraph();
		const tab = theWebUI.settings['webui.selected_tab.keep'] ?
					theWebUI.settings['webui.selected_tab.last'] : 'lcont';
		theTabs.show(tab);
		this.activeView = tab;

		if (!this.settings["webui.show_cats"]) {
			$("#offcanvas-sidepanel, #HDivider").hide();
		} else {
			$("#offcanvas-sidepanel, #HDivider").show();
		}
		if (!this.settings["webui.show_dets"] || !theWebUI.systemInfo.rTorrent.started) {
			$("#tdetails, #VDivider").hide();
		} else {
			$("#tdetails, #VDivider").show();
		}
		theDialogManager.setEffects( iv(this.settings["webui.effects"])*200 );
//		this.setStatusUpdate();
		$.each(this.tables, function(ndx,table)
		{
			// is torrent name normalizing enabled?
			if (ndx === 'trt' && theWebUI.settings["webui.normalize_torrent_name"]) {
				table.columns.find(c => c.id === 'name').type = TYPE_STRING_LABEL;
			}
			const columns = ndx === "trk" && !theWebUI.systemInfo.rTorrent.trackerStatusCommands?.length
				? table.columns.filter(({ id }) => id !== "status")
				: table.columns;
			table.obj.create($$(table.container), columns, ndx);
			// legacy support of numeric sortId, sortId2
			for(const name of ['sortId', 'sortId2']) {
				const col = Number.parseInt(table.obj[name]);
				if(Number.isInteger(col)) {
					table.obj[name] = table.obj.getIdByCol(col);
				}
			}
		});
		$(".stable").toggleClass("alternate", !!theWebUI.settings["webui.alternate_color"]);
		$("body").toggleClass("compact", !!theWebUI.settings["webui.compact_rows"]);
		table = this.getTable("plg");
		if(table)
		{
			$.each( thePlugins.list, function(ndx,plugin)
			{
				table.addRowById(
				{
					name: plugin.name,
					version: plugin.version,
					author: plugin.author,
					descr: plugin.descr,
					status: plugin.enabled ? 1 : 0,
					launch: plugin.launched ? (plugin.canBeLaunched() ? 1 : 2) : 0
				}, "_plg_"+plugin.name);
			});
		}
		if(!theWebUI.systemInfo.rTorrent.started)
			$(theWebUI.getTable("trt").scp).text(theUILang.noTorrentList).show();

		theWebUI.categoryList.config(this.settings);
		// Setup quick search
		const searchField = $$("query");
		searchField.addEventListener("focus", theWebUI.updateQuickSearch);
		searchField.addEventListener("input", theWebUI.updateQuickSearch);
		theWebUI.updateQuickSearch();

		// user must be able add peer when peers are empty
		$("#PeerList .stable-body").mouseclick(function(e)
		{
			if(e.which==3 && $(e.target).hasClass('stable-body'))
			{
				theWebUI.prsSelect(e,null);
				return(true);
			}
			return(false);
		});

		this.registerMagnetHandler();
		this.configured = true;
	},

	registerMagnetHandler: function()
	{
		if(typeof navigator.registerProtocolHandler == 'function')
		{
			var url = window.location.href.substr(0,window.location.href.lastIndexOf("/")) + "/php/addtorrent.php?url=%s";
			if( ((typeof navigator.isProtocolHandlerRegistered != 'function') ||
				!navigator.isProtocolHandlerRegistered('magnet', url)) &&
				theWebUI.settings["webui.register_magnet"])
			{
				navigator.registerProtocolHandler("magnet", url, "RuTorrent");
			}
		}
		else
		{
			$($$('webui.register_magnet')).attr('disabled',true);
			$($$('lbl_webui.register_magnet')).addClass('disabled');
		}
	},

	setStatusUpdate: function()
	{
		if(this.sTimer)
		{
			window.clearInterval(this.sTimer);
			this.sTimer = null;
		}
		this.sTimer = window.setInterval(this.updateStatus, 1000);
	},

//
// plugins
//

	plgSelect: function(e, id)
	{
		if($type(id) && (e.which==3))
		{
		        theContextMenu.clear();
		        if(this.getTable("plg").selCount > 1)
		        {
				theContextMenu.add([theUILang.plgShutdown, () => theWebUI.plgShutdown()]);
				theContextMenu.add([CMENU_CHILD, theUILang.plgLaunch,
					[
						[theUILang.EnableTracker, () => theWebUI.plgLaunch(true)],
						[theUILang.DisableTracker, () => theWebUI.plgLaunch(false)]
					]]);
			}
			else
			{
				var plugin = thePlugins.get(id.substr(5));
				theContextMenu.add([theUILang.plgShutdown, (plugin.enabled && plugin.canShutdown()) ? () => theWebUI.plgShutdown() : null]);
				theContextMenu.add([CMENU_CHILD, theUILang.plgLaunch,
					[
						[theUILang.EnableTracker, !plugin.launched && plugin.canBeLaunched() ? () => theWebUI.plgLaunch(true) : null],
						[theUILang.DisableTracker, plugin.launched && plugin.canBeLaunched() ? () => theWebUI.plgLaunch(false) : null]
					]]);
				if(plugin.help)
				{
					theContextMenu.add([CMENU_SEP]);
					theContextMenu.add([theUILang.Help, () => openExternalURL(plugin.help) ]);
				}
			}
	   		theContextMenu.show(e.clientX,e.clientY);
			return(true);
		}
		return(false);
   	},

	plgShutdown : function()
	{
		var table = this.getTable("plg");
   		var sr = table.rowSel;
   		var str = "";
   		for(var k in sr)
   		{
      			if(sr[k])
      			{
      				var name = k.substr(5);
	      			var plugin = thePlugins.get(name);
      			        if(plugin.enabled && plugin.canShutdown())
            				str += "&hash=" + name;
         		}
      		}
		if(str.length>0)
	      		this.request("?action=doneplugins&s=done" + str, [this.plgRefresh, this]);
        },

	plgLaunch : function(enable)
	{
		var table = this.getTable("plg");
   		var sr = table.rowSel;
   		var str = "";
   		for(var k in sr)
   		{
      			if(sr[k])
      			{
      				var name = k.substr(5);
	      			var plugin = thePlugins.get(name);
      			        if( (enable ^ plugin.launched) && plugin.canBeLaunched())
            				str += "&hash=" + name;
         		}
      		}
		if(str.length>0)
	      		this.request("?action=doneplugins&s="+(enable ? "launch" : "unlaunch") + str, [this.plgRefresh, this]);
        },

        plgRefresh : function()
        {
        	table = this.getTable("plg");
		$.each( thePlugins.list, function(ndx,plugin)
		{
			table.setValueById( "_plg_"+plugin.name, "status", plugin.enabled ? 1 : 0 );
			table.setValueById( "_plg_"+plugin.name, "launch", plugin.launched ? (plugin.canBeLaunched() ? 1 : 2) : 0 );
		});
        },

//
// settings
//

	initSettings: function(newSettings)
	{
		// Add webui settings for the first time
		this.addSettings(newSettings);

		// Mark JSON file as loaded. Initialize UI if plugins are loaded
		this.jsonLoaded = true;
		this.initFinish();
	},

	addSettings: function(newSettings)
	{
		$.each(newSettings, function(i,v)
		{
			switch(v)
			{
				case "true":
				case "auto":
				case "on":
				{
					newSettings[i] = 1;
					break;
				}
				case "false":
				{
					newSettings[i] = 0;
					break;
				}
         		}
		});
		newSettings["webui.lang"] = GetActiveLanguage();
		$.extend(this.settings,newSettings);
		this._sizeDecimalCache = null;
   		this.loadSettings();
   	},

	loadSettings: function()
	{
		for (const i in this.settings)
		{
			const v = this.settings[i];
			const el = $$(i);
			if(el)
			{
				if(el.tagName === "INPUT" && el.type === "checkbox")
					el.checked = (v!=0);
				else
					$(el).val(theWebUI.settingShown(i,v));
				$(el).trigger('change');
			}
		}
		if($type(this.settings["webui.search"]))
			theSearchEngines.set(this.settings["webui.search"],true);
		this.showSocketAllocBudget();
   	},

	// Settings the dialog shows in a larger unit than rtorrent keeps them in,
	// as the size of that unit in rtorrent's.
	settingUnits:
	{
		max_memory_usage: 1048576,
		upload_rate: 1024,
		download_rate: 1024
	},

	// What the dialog shows for a setting: rounded up to a whole unit where it
	// has one, so the field can differ from the daemon's value by up to a unit.
	settingShown: function(name, value)
	{
		var unit = this.settingUnits[name];
		return(unit ? Math.ceil(value/unit) : value);
	},

	// rtorrent only accepts an open files/HTTP pair that fits the socket
	// manager's budget, and refuses the whole write otherwise. Report the
	// limit next to the fields rather than let it be discovered by failing.
	socketAllocBudget: function()
	{
		// loadSettings() also runs before getplugins.php has filled in systemInfo.
		if(!$type(this.systemInfo) || !$type(this.systemInfo.rTorrent))
			return(0);
		return(iv(this.systemInfo.rTorrent.socketAllocBudget));
	},

	socketAllocLimit: function(name)
	{
		if(!$type(this.systemInfo) || !$type(this.systemInfo.rTorrent))
			return(0);
		return(iv(this.systemInfo.rTorrent[name]));
	},

	showSocketAllocBudget: function()
	{
		var budget = this.socketAllocBudget();
		if(!budget)
			return;
		$('#socket_alloc_budget').text(theUILang.Glob_alloc_budget+' '+budget+'.');
		$('#socket_alloc_budget_row').show();
	},

	// A numeric setting travels as an XMLRPC integer, which holds a finite
	// number within 64 bits. Anything else is refused here, before any part
	// of the batch is sent.
	numbersAccepted: function(values)
	{
		if(!values.length)
			return(true);
		noty(theUILang.Glob_number_refused+' ('+values.join(', ')+').','error');
		return(false);
	},

	socketAllocationAccepted: function()
	{
		var filesField = $('#max_open_files');
		var httpField = $('#max_open_http');

		// The Connection page is removed for users without the permission, so
		// the fields are absent rather than empty and there is nothing to check.
		if(!filesField.length || !httpField.length)
			return(true);

		// A cleared numeric field means "leave unchanged". Validate the last
		// known value so another setting can still be saved in the same pass.
		var filesValue = filesField.val();
		var httpValue = httpField.val();
		var files = iv(filesValue==="" ? this.settings.max_open_files : filesValue);
		var http = iv(httpValue==="" ? this.settings.max_open_http : httpValue);
		var filesMin = this.socketAllocLimit('socketFilesAllocMin');
		var filesMax = this.socketAllocLimit('socketFilesAllocMax');
		var httpMax = this.socketAllocLimit('socketHttpAllocMax');

		if(filesMin && (files<filesMin))
		{
			noty(theUILang.Glob_alloc_files_min+' '+filesMin+' ('+files+').','error');
			return(false);
		}
		if(filesMax && (files>filesMax))
		{
			noty(theUILang.Glob_alloc_files_max+' '+filesMax+' ('+files+').','error');
			return(false);
		}
		if(httpMax && (http>httpMax))
		{
			noty(theUILang.Glob_alloc_http_max+' '+httpMax+' ('+http+').','error');
			return(false);
		}
		if(!socketAllocationFits(this.socketAllocBudget(),files,http))
		{
			noty(theUILang.Glob_alloc_exceeded+' '+this.socketAllocBudget()+' ('+(files+http)+').','error');
			return(false);
		}
		return(true);
	},

	setSettings: function() {
		// Serialize only this browser's Save/restore/refresh chain. rTorrent does
		// not provide a transaction boundary against another client.
		if(this.settingsSavePending)
			return;
		var req = '';
		var needSave = false;
		var needResize = false;
		let needCatListSync = false;
		var reply = null;
		var pendingRTorrentSettings = {};
		var unrepresentableNumbers = [];
		var emptyLimitLeavesUnchanged = {
			max_uploads_global: true,
			max_downloads_global: true,
			max_memory_usage: true,
			max_open_files: true,
			max_open_http: true
		};
		$.each(this.settings, function(i,v) {
			var o = $$(i);
			if (o) {
				o = $(o);
				var numericInput = o.hasClass("num") || o.is("input[type=number]");
				var nv = o.is("input:checkbox") ? (o.prop('checked') ? 1 : 0) : o.val();
				// Clearing one of these five rTorrent limits is not an instruction to
				// write zero. Other numeric inputs may use empty as a real UI sentinel.
				if(nv==="" && emptyLimitLeavesUnchanged[i]===true)
					return;
				var unit = theWebUI.settingUnits[i];
				if(unit)
				{
					// A field still showing what loadSettings() put in it is
					// unchanged, although that times the unit is not the value
					// rtorrent has.
					if(String(nv)===String(theWebUI.settingShown(i,v)))
						return;
					nv *= unit;
				}
				if(nv!=v)
				{
					if((/^webui\./).test(i))
					{
						theWebUI.settings[i] = nv;
						theWebUI._sizeDecimalCache = null;
						needSave = true;
						switch(i) {
						        case "webui.effects":
						        {
								theDialogManager.setEffects( iv(nv)*200 );
								break;
							}
							case "webui.alternate_color": {
								$(".stable").toggleClass("alternate", !!nv);
								break;
							}
							case "webui.compact_rows": {
								$("body").toggleClass("compact", !!nv);
								$.each(theWebUI.tables, function(ndx,table)
								{
									table.obj._trHeight = 0;
								});
								break;
							}
							case "webui.show_cats": {
								$("#offcanvas-sidepanel").toggle();
								needResize = true;
								break;
							}
							case "webui.show_dets":
							{
								$("#tdetails").toggle();
								needResize = true;
								break;
							}
							case "webui.lang":
							{
								SetActiveLanguage(nv);
								reply = theWebUI.reload;
								break;
							}
							case "webui.register_magnet":
							case "webui.normalize_torrent_name":
							{
								reply = theWebUI.reload;
								break;
							}
							case "webui.fullrows":
							{
								$.each(theWebUI.tables, function(ndx,table)
								{
						      			table.obj.maxRows = iv(nv);
						      			table.obj.refreshRows();
								});
								break;
							}
							case "webui.no_delaying_draw":
							{
								$.each(theWebUI.tables, function(ndx,table)
								{
						      			table.obj.noDelayingDraw = iv(nv);
								});
								break;
							}
							case "webui.update_interval":
							{
								if(theWebUI.systemInfo.rTorrent.started)
									theWebUI.resetInterval();
								break;
							}
							case "webui.speedgraph.max_seconds":
							{
								theWebUI.speedGraph.setMaxSeconds(parseInt(theWebUI.settings['webui.speedgraph.max_seconds']))
								theWebUI.speedGraph.draw();
								break;
							}
							case "webui.show_viewlabelsize":
							case "webui.show_statelabelsize":
							case "webui.show_labelsize":
							case "webui.show_searchlabelsize":
							case "webui.labelsize_rightalign":
							case "webui.show_label_text_overflow":
							case "webui.show_view_panel":
							{
								needCatListSync = true;
								break;
							}
						}
					}
					else
					{
						// Keep the read-back model at daemon-confirmed values until the
						// entire rTorrent batch passes local preflight and is actually sent.
						pendingRTorrentSettings[i] = nv;
						// A number input is a numeric setting whether or not it also
						// carries the legacy "num" class, and the prefix decides both
						// the cast in action.php and which settings take the socket
						// allocation path.
						var k_type = o.is("input:checkbox") || o.is("select") || numericInput ? "n" : "s";
						if(numericInput && (nv!=="") && (xmlrpcInteger(nv)===null))
							unrepresentableNumbers.push(nv);
						req+=("&s="+k_type+i+"&v="+encodeURIComponent(nv));
					}
				}
			}
		});
		if (needCatListSync)
		{
			const c = this.categoryList;
			c.refresh(...c.statistic.panelIds);
			c.syncFn();
		}
		if(needResize)
			this.resize();
		if((req.length>0) && theWebUI.systemInfo.rTorrent.started &&
			this.numbersAccepted(unrepresentableNumbers) &&
			this.socketAllocationAccepted())
		{
			$.each(pendingRTorrentSettings, function(i,v) { theWebUI.settings[i] = v; });
			this.settingsSavePending = true;
			this.setSettingsSaveButtons(true);
			this.deferredSettingsSave = needSave ? { reply: reply } : null;
			var request = new rTorrentStub(this.url + "?action=setsettings" + req);
			request.onSetsettingsFailure = function() { theWebUI.refreshSettingsAfterFailedSave(); };
			request.onIndeterminateFailure = function() { theWebUI.finishSettingsSaveIndeterminate(); };
			this.request(request,[this.finishSettingsSave, this],true);
		}
		else if(needSave)
			this.save(reply);
	},

	finishSettingsSave: function()
	{
		var deferredSave = this.deferredSettingsSave;
		this.deferredSettingsSave = null;
		if(deferredSave)
			this.save(deferredSave.reply, this.releaseSettingsSave.bind(this));
		else
			this.releaseSettingsSave();
	},

	releaseSettingsSave: function()
	{
		$("#settings_save_indeterminate").empty().hide();
		this.settingsSavePending = false;
		this.setSettingsSaveButtons(false);
	},

	finishSettingsSaveIndeterminate: function()
	{
		// Do not let a deferred reload erase the only same-document lock while the
		// server may still be applying the write or its restore.
		this.deferredSettingsSave = null;
		var message = theUILang.Settings_save_indeterminate;
		var persistent = $("#settings_save_indeterminate");
		if(!persistent.length)
			persistent = $("<div>").attr({id:"settings_save_indeterminate",role:"alert","aria-live":"assertive"})
				.addClass("alert alert-danger").insertBefore("#st_btns");
		persistent.text(message).show();
		noty(message,"error");
	},

	setSettingsSaveButtons: function(disabled)
	{
		$("#st_btns").find("button").not(".Cancel").prop("disabled", disabled);
	},

	refreshSettingsAfterFailedSave: function()
	{
		var request = new rTorrentStub(this.url + "?action=getsettings");
		request.onXMLFailure = this.finishSettingsSave.bind(this);
		this.requestWithTimeout(request, [this.finishSettingsRefresh, this],
			function() { theWebUI.timeout(); theWebUI.finishSettingsSave(); },
			function(status, text, state) { theWebUI.error(status, text, state); theWebUI.finishSettingsSave(); }, true);
	},

	finishSettingsRefresh: function(data)
	{
		this.addSettings(data);
		this.finishSettingsSave();
	},

   	reload: function()
   	{
		window.location.reload();
   	},

   	showSettings: function()
	{
		if($("#stg").is(":visible"))
			theDialogManager.hide("stg");
		else
		{
			if(this.systemInfo.rTorrent.started)
		   		this.request("?action=getsettings", [this.addAndShowSettings, this], true);
			else
				this.addAndShowSettings();
		}
   	},

	addAndShowSettings: function(data)
	{
	        if(data)
			this.addSettings(data);
		theDialogManager.show("stg");
	},

	save: function(reply, onTerminal)
	{
		if(!theWebUI.configured)
		{
			if(onTerminal)
				onTerminal();
			return;
		}
	        $.each(theWebUI.tables, function(ndx,table)
		{
	   		var width = [];
	   		var enabled = [];
	   		for(i = 0; i < table.obj.cols; i++)
   			{
      				width.push( table.obj.getColWidth(i) );
	      			enabled.push( table.obj.isColumnEnabled(i) );
			}
			theWebUI.settings["webui."+ndx+".colwidth"] = width;
			theWebUI.settings["webui."+ndx+".colenabled"] = enabled;
			theWebUI.settings["webui."+ndx+".colorder"] = table.obj.colOrder;
			theWebUI.settings["webui."+ndx+".sindex"] = table.obj.sortId;
			theWebUI.settings["webui."+ndx+".rev"] = table.obj.reverse;
			theWebUI.settings["webui."+ndx+".sindex2"] = table.obj.sortId2;
			theWebUI.settings["webui."+ndx+".rev2"] = table.obj.secRev;
		});

		theWebUI.settings['webui.selected_tab.last'] = theWebUI.activeView;
		var cookie = {};
		theWebUI.settings["webui.search"] = theSearchEngines.current;
		for(const [i,v] of Object.entries(theWebUI.settings))
		{
			if((/^webui\./).test(i))
				cookie[i] = v;
		}
		// We must encode the URL here to avoid injection with the "&" symbol from search results
		var query = "?action=setuisettings&v=" + encodeURIComponent(JSON.stringify(cookie));
		if(onTerminal)
		{
			var finished = false;
			var finish = function()
			{
				if(!finished)
				{
					finished = true;
					onTerminal();
				}
			};
			var request = new rTorrentStub(theWebUI.url + query);
			request.handleUnauthorizedAsError = true;
			theWebUI.requestWithTimeout(request,
				function(data) { try { if(reply) reply(data); } finally { finish(); } },
				function() { try { theWebUI.timeout(); } finally { finish(); } },
				function(status, text, state) { try { theWebUI.error(status, text, state); } finally { finish(); } });
		}
		else
			theWebUI.request(query, reply);
	},

//
// peers
//

	updatePeers: function(hash)
	{
		if (this.dID && this.dID == hash)
			this.getPeers(hash, true);
	},

	getPeers: function(hash, isUpdate)
	{
		if (!isUpdate)
		{
			const table = this.getTable("prs");
			table.clearRows();
			table.updateRows(this.peers[hash] || {});
		}
		this.request("?action=getpeers&hash=" + hash, [this.addPeers, this, hash]);
	},

	addPeers: function(data, hash)
	{
		// A getpeers answer can arrive after its torrent stopped being shown,
		// or after it disappeared from the list entirely. Ignore a hash we no
		// longer know: caching it would leak, because the cleanup loop below
		// only walks the torrents that are still there.
		if (!Object.prototype.hasOwnProperty.call(this.torrents, hash))
			return;
		const table = this.getTable("prs");
		for (const peer of Object.values(data))
		{
			peer.name = peer.name+':'+peer.port;
			peer.attr =
			{
				...peer.attr,
				ip: peer.ip,
				snubbed: peer.snubbed ? 'on' : 'off'
			};
		}
		this.peers[hash] = data;
		// Only the shown torrent may touch the peer table. Clearing it here
		// would wipe the rows of whatever torrent is actually open; the paths
		// that own that decision -- getPeers() on a fresh open, and
		// clearDetails() when the details block closes -- clear it themselves.
		if (this.dID == hash)
			table.updateRows(this.peers[hash]);
	},

	prsSelect: function(e, id)
	{
		if(theWebUI.createPeerMenu(e, id))
	   		theContextMenu.show(e.clientX,e.clientY);
   	},

	getPeerIds: function(cmd)
	{
		const table = this.getTable("prs");
		const selected = table.getSelected();
		const peerIds = ['kick', 'ban'].includes(cmd) ? selected : selected
			.filter((row) => cmd === (table.getAttr(row, 'snubbed') == 'on' ? 'unsnub' : 'snub'));
		return peerIds.map((sId) => `&f=${sId}`).join('');
   	},

	getPeerIpQueryUrl: function(peerId)
	{
		const ip = this.getTable("prs").getAttr(peerId, 'ip');
		return ip ? (theURLs.IPQUERYURL + ip.replace(/^\[?(.+?)\]?$/, '$1')) : '#';
	},

	addNewPeer: function()
	{
		this.request("?action=addpeer&hash="+this.dID+"&f="+encodeURIComponent($("#peerIP").val()), [this.updatePeers,this]);
	},

	setPeerState: function(cmd)
	{
   		var prs = this.getPeerIds(cmd);
		if(prs.length)
	   		this.request("?action="+cmd+"&hash="+this.dID+prs, [this.updatePeers,this]);
	},

   	createPeerMenu : function(e, id)
	{
   		var ret = false;
   		if(e.which == 3)
		{
	   		theContextMenu.clear();
			const table = theWebUI.getTable("prs");
			const selCount = table.selCount;
	   		if(this.dID && $type(this.torrents[this.dID]))
   			{
				theContextMenu.add([theUILang.peerAdd,
					(this.torrents[this.dID].private==0) &&
					this.isTorrentCommandEnabled('addpeer',this.dID) &&
					(theWebUI.systemInfo.rTorrent.iVersion>=0x804) ?
					() => theDialogManager.show('padd')	: null]);
				ret = true;
				if(selCount && theWebUI.systemInfo.rTorrent.iVersion>=0x807)
				{
					theContextMenu.add([theUILang.peerBan, this.isTorrentCommandEnabled('ban',this.dID) ? () => theWebUI.setPeerState('ban') : null]);
					theContextMenu.add([theUILang.peerKick, this.isTorrentCommandEnabled('kick',this.dID) ? () => theWebUI.setPeerState('kick') : null]);
		   			if(selCount > 1)
	   				{
						theContextMenu.add([theUILang.peerSnub, this.isTorrentCommandEnabled('snub',this.dID) ? () => theWebUI.setPeerState('snub') : null]);
						theContextMenu.add([theUILang.peerUnsnub, this.isTorrentCommandEnabled('unsnub',this.dID) ? () => theWebUI.setPeerState('unsnub') : null]);
					}
					else if (id in table.rowdata)
	                {
					if(table.getAttr(id, 'snubbed') != 'on')
						theContextMenu.add([theUILang.peerSnub, this.isTorrentCommandEnabled('snub',this.dID) ? () => theWebUI.setPeerState('snub') : null]);
						else
							theContextMenu.add([theUILang.peerUnsnub, this.isTorrentCommandEnabled('unsnub',this.dID) ? () => theWebUI.setPeerState('unsnub') : null]);
	      			}
		        	theContextMenu.add([CMENU_SEP]);
				}
			}
			if(selCount === 1)
			{
				$(theContextMenu.obj)
					.append(
						$('<li>')
						.addClass('menuitem')
						.append(
							$('<a>')
							.addClass(['menu-cmd'])
							.attr({
								'rel': 'noreferrer noopener',
								'target': '_blank',
								'href': this.getPeerIpQueryUrl(id)})
							.text(theUILang.peerDetails)));
			}
		}
		return(ret);
   	},

//
// trackers
//

	trkIsPrivate: function(url)
	{
		return(
			(/(http|https|udp):\/\/(?:[0-9]{1,3}\.){3}[0-9]{1,3}((:(\d){2,5})|).*(\/a.*(\?.+=.+|\/.+)|\?.+=.+)/i).test(url) ||
			(/(http|https|udp):\/\/(?:[0-9]{1,3}\.){3}[0-9]{1,3}((:(\d){2,5})|)\/.*[0-9a-z]{8,32}\/a/i).test(url) ||
			(/(http|https|udp):\/\/[a-z0-9-.]+\.[a-z]{2,253}((:(\d){2,5})|).*(\/a.*(\?.+=.+|\/.+)|\?.+=.+)/i).test(url) ||
			(/(http|https|udp):\/\/[a-z0-9-.]+\.[a-z]{2,253}((:(\d){2,5})|)\/.*[0-9a-z]{8,32}\/a/i).test(url) ? 1 : 0 );
	},

   	trkSelect: function(e, id)
	{
		if($type(id))
		{
			var arr = id.split('_t_');
	   		var ind = iv(arr[1]);
   			if(theWebUI.createTrackerMenu(e, ind))
		   		theContextMenu.show(e.clientX,e.clientY);
		}
   	},

	updateTrackers: function(hash)
	{
		if (this.dID && this.dID == hash)
			this.getTrackers(hash, true);
	},

	getTrackers: function(hash, isUpdate)
	{
		if (!isUpdate) {
			const table = this.getTable('trk');
			table.clearRows();
			table.updateRows(this.trackers[hash] || {});
		}
		if (!isUpdate || this.trackerRequest?.hash !== hash)
			this.trackerRequest = { hash, sent: 0, applied: 0 };
		const trackerRequest = this.trackerRequest;
		const sequence = ++trackerRequest.sent;
		this.request("?action=gettrackers&hash=" + hash, (data) => {
			// A newer request may still be pending. Keep the latest reply that has arrived.
			if (this.trackerRequest !== trackerRequest || sequence <= trackerRequest.applied)
				return;
			trackerRequest.applied = sequence;
			this.addTrackers(data);
		});
	},

	getAllTrackers: function(arr)
	{
		if(!arr.length)
			return;
		var req = (arr.length > 50 && typeof thePlugins !== "undefined" && thePlugins.isInstalled("httprpc"))
			? "?action=getalltrackers"
			: "?action=getalltrackers&hash=" + arr.join("&hash=");
		this.request(req, (data) => {
			// Bulk replies lack per-tracker status. Preserve any detail already cached.
			const entries = Object.entries(data).filter(([hash]) =>
				!this.trackers[hash]?.some((trk) => trk.status));
			this.addTrackers(Object.fromEntries(entries));
		});
   	},

	addTrackers: function(data)
	{
		const table = this.getTable("trk");
		for (const [hash, trackers] of Object.entries(data)) {
			for (const [i, trk] of Object.entries(trackers)) {
				trk.private = this.trkIsPrivate(trk.name);
				trk.last = iv(trk.last) ? $.now()/1000 - iv(trk.last) - theWebUI.deltaTime/1000 : -1;
				trk.attr = { ...trk.attr, id: hash + "_t_" + i };
			}
			this.trackers[hash] = trackers;
		}
		table.updateRows(this.trackers[this.dID] || {});
		this.updateDetails();
	},

   	createTrackerMenu : function(e, ind)
	{
   		if(e.which!=3)
      			return(false);
   		theContextMenu.clear();
   		if( this.dID && $type(this.trackers[this.dID]) )
   		{
	   		if(this.getTable("trk").selCount > 1)
   			{
				theContextMenu.add([theUILang.EnableTracker, this.isTorrentCommandEnabled('trkstate',this.dID) ? () => theWebUI.setTrackerState(theWebUI.dID,1) : null]);
				theContextMenu.add([theUILang.DisableTracker, this.isTorrentCommandEnabled('trkstate',this.dID) ? () => theWebUI.setTrackerState(theWebUI.dID,0) : null]);
	      		}
   			else
   			{
      				if(this.trackers[this.dID][ind].enabled == 0)
	      			{
					theContextMenu.add([theUILang.EnableTracker, this.isTorrentCommandEnabled('trkstate',this.dID) ? () => theWebUI.setTrackerState(theWebUI.dID,1) : null]);
	      				theContextMenu.add([theUILang.DisableTracker]);
         			}
	      			else
      				{
	      				theContextMenu.add([theUILang.EnableTracker]);
					theContextMenu.add([theUILang.DisableTracker, this.isTorrentCommandEnabled('trkstate',this.dID) ? () => theWebUI.setTrackerState(theWebUI.dID,0) : null]);
	         		}
      			}
			if(theWebUI.systemInfo.rTorrent.iVersion>=0x809)
			{
		   		theContextMenu.add([CMENU_SEP]);
				theContextMenu.add([theUILang.updateTracker, this.isTorrentCommandEnabled("updateTracker",this.dID) ? () => theWebUI.updateTracker() : null]);
			}
		}
		return(true);
   	},

	setTrackerState: function(id, swtch)
	{
   		var trk = this.getTrackerIds(id, swtch);
   		this.request("?action=settrackerstate&hash=" + id + "&p=" + swtch + trk);
   	},

	getTrackerIds: function(id, swtch)
	{
		var table = this.getTable("trk");
   		var sr = table.rowSel;
   		var str = "";
   		for(var k in sr)
   		{
      			if(sr[k])
      			{
				var arr = k.split('_t_');
         			var i = iv(arr[1]);
         			if(this.trackers[id][i].enabled != swtch)
         			{
            				str += "&f=" + i;
            				this.trackers[id][i].enabled = swtch;
            				table.setValueById(id + "_t_" + i, "enabled", swtch);
            			}
         		}
      		}
   		return(str);
   	},

//
// files
//

	updateFiles: function(hash)
	{
	        if(this.dID && this.dID == hash)
      			this.getFiles(hash, true);
   	},

	redrawFiles: function(hash)
	{
		if(this.dID == hash)
      		{
	      		var table = this.getTable("fls");
	      		for(var i in this.files[hash])
      			{
       				var sId = hash + "_f_" + i;
       				var file = this.files[hash][i];
       				file.percent = (file.size > 0) ? theConverter.round((file.done/file.size)*100,1): "100.0";
         			if(this.settings["webui.fls.view"])
         			{
					table.setRowById(file, sId, file.icon, file.attr);
				}
				else
				{
					if(!$type(this.dirs[hash]))
						this.dirs[hash] = new rDirectory();
					this.dirs[hash].addFile(file, i);
				}
			}
			if(!this.settings["webui.fls.view"] && this.dirs[hash])
			{
				var dir = this.dirs[hash].getDirectory();
				for(i in dir)
				{
					var entry = dir[i];
					if(entry.link!=null)
						table.setRowById(entry.data, i, entry.icon, {link: entry.link});
				}
				for(i in dir)
				{
					entry = dir[i];
					if(entry.link==null)
						table.setRowById(entry.data, i, entry.icon, {link: undefined});
				}
			}
		}
	},

	getFiles: function(hash, isUpdate)
	{
		var table = this.getTable("fls");
		if(!isUpdate)
			table.clearRows();
   		if($type(this.files[hash]) && !isUpdate)
      			this.redrawFiles(hash);
   		else
   		{
      			if(!$type(this.files[hash]))
         			this.files[hash] = new Array(0);
      			this.request("?action=getfiles&hash=" + hash, [this.addFiles, this]);
      		}
   	},

	addFiles: function(data)
	{
		$.extend(this.files,data);
		for( var hash in data )
	      		this.redrawFiles(hash);
   	},

	flsSelect: function(e, id)
	{
		if($type(id))
		{
	   		var p = null;
	   		if(theWebUI.settings["webui.fls.view"])
			{
				var arr = id.split('_f_');
		   		p = theWebUI.files[theWebUI.dID][iv(arr[1])];
			}
			else
				p = theWebUI.dirs[theWebUI.dID].getEntry(id);
   			if(theWebUI.createFileMenu(e, p))
				theContextMenu.show(e.clientX,e.clientY);
		}
   	},

	createFileMenu: function(e, p)
	{
   		if(e.which!=3)
      			return(false);
   		var id = this.dID;
   		theContextMenu.clear();
		var _bf = [];
		var table = this.getTable("fls");
		if(table.selCount > 1)
   		{
			_bf.push([theUILang.High_priority, () => theWebUI.setPriority(id,2)]);
			_bf.push([theUILang.Normal_priority, () => theWebUI.setPriority(id,1)]);
			_bf.push([CMENU_SEP]);
			_bf.push([theUILang.Dont_download, () => theWebUI.setPriority(id,0)]);
		}
   		else
	   		if(p!=null)
   			{
				_bf.push([theUILang.High_priority, (p.priority == 2) ? null : () => theWebUI.setPriority(id,2)]);
				_bf.push([theUILang.Normal_priority, (p.priority == 1) ? null : () => theWebUI.setPriority(id,1)]);
	   		        _bf.push([CMENU_SEP]);
				_bf.push([theUILang.Dont_download, (p.priority == 0) ? null : () => theWebUI.setPriority(id,0)]);
	      		}
	      	if(_bf.length && this.isTorrentCommandEnabled('setprio',this.dID) )
	      		theContextMenu.add([CMENU_CHILD, theUILang.Priority, _bf]);
		else
			theContextMenu.add([theUILang.Priority]);

		if(theWebUI.systemInfo.rTorrent.iVersion>=0x809)
		{
			_bf = [];
			if(table.selCount > 1)
   			{
				_bf.push([theUILang.prioritizeNormal, () => theWebUI.setPrioritize(id,0)]);
				_bf.push([CMENU_SEP]);
				_bf.push([theUILang.prioritizeFirst, () => theWebUI.setPrioritize(id,1)]);
				_bf.push([theUILang.prioritizeLast, () => theWebUI.setPrioritize(id,2)]);
			}
   			else
	   			if(p!=null)
	   			{
					_bf.push([theUILang.prioritizeNormal, !p.prioritize ? null : () => theWebUI.setPrioritize(id,0)]);
					_bf.push([CMENU_SEP]);
					_bf.push([theUILang.prioritizeFirst, (p.prioritize == 1) ? null : () => theWebUI.setPrioritize(id,1)]);
					_bf.push([theUILang.prioritizeLast, (p.prioritize == 2) ? null : () => theWebUI.setPrioritize(id,2)]);
		      		}
		      	if(_bf.length && this.isTorrentCommandEnabled('setprioritize',this.dID) )
	      			theContextMenu.add([CMENU_CHILD, theUILang.DLStrategy, _bf]);
			else
				theContextMenu.add([theUILang.DLStrategy]);
		}
		var _bf1 = [];
		if(this.settings["webui.fls.view"])
		{
			_bf1.push([theUILang.AsList]);
			_bf1.push([theUILang.AsTree, () => theWebUI.toggleFileView()]);
		}
		else
		{
			_bf1.push([theUILang.AsList, () => theWebUI.toggleFileView()]);
			_bf1.push([theUILang.AsTree]);
		}
		theContextMenu.add([CMENU_CHILD, theUILang.View, _bf1]);
		return(true);
   	},

	toggleFileView: function()
	{
		this.settings["webui.fls.view"] = !this.settings["webui.fls.view"];
		this.getTable("fls").clearRows();
		if(this.dID!="")
			this.redrawFiles(this.dID);
		this.save();
	},

	getFileIds: function(id, p, property)
	{
   		var sr = this.getTable("fls").rowSel;
   		var str = "";
   		var needSort = false;
   		for(var k in sr)
   		{
      			if(sr[k] == true)
      			{
      				if(this.settings["webui.fls.view"])
      				{
					var arr = k.split('_f_');
	         			var i = iv(arr[1]);
        	 			if(!property || (this.files[id][i][property] != p))
         				{
						str += "&f=" + i;
	            				needSort = true;
        	    			}
        			}
        			else
        			{
				        var dir = theWebUI.dirs[id];
				        var ids = new Array();
				        dir.getFilesIds(ids,dir.current,k,p);
				        for(i in ids)
						str += "&f=" + ids[i];
					needSort = true;
        			}
         		}
      		}
      		if(needSort)
			this.getTable("fls").Sort();
   		return(str);
   	},

	setPriority: function(id, p)
	{
   		var fls = this.getFileIds(id, p, "priority");
   		this.request("?action=setprio&hash=" + id + "&p=" + p + fls, [this.updateFiles, this]);
   	},

   	setPrioritize: function(id, p)
	{
   		var fls = this.getFileIds(id, p, null);
   		this.request("?action=setprioritize&hash=" + id + "&p=" + p + fls, [this.updateFiles, this]);
   	},

//
// torrents
//

	trtSelect: function(e, id)
	{
		var table = theWebUI.getTable("trt");
		var hash = table.getFirstSelected();
		if((table.selCount==1) && hash)
			theWebUI.showDetails(hash, true);
		else
		{
			theWebUI.dID = "";
			theWebUI.clearDetails();
		}
		if(e.which==3)
		{
			theWebUI.createMenu(e, id);
			theContextMenu.show(e.clientX,e.clientY);
		}
	},

	trtDeselect: function()
	{
		this.getTable("trt").clearSelection();
	},

	createMenu: function(e, id)
	{
   		var table = this.getTable("trt");
   		theContextMenu.clear();
   		if(table.selCount > 1)
   		{
			theContextMenu.add([CMENU_SEL, theUILang.Torrents + ": " + table.selCount, () => theWebUI.trtDeselect()]);
			theContextMenu.add([CMENU_SEP]);
			theContextMenu.add([theUILang.Start, () => theWebUI.start()]);
			theContextMenu.add([theUILang.Pause, () => theWebUI.pause()]);
			theContextMenu.add([theUILang.Stop, () => theWebUI.stop()]);
			theContextMenu.add([theUILang.Force_recheck, () => theWebUI.recheck()]);
			theContextMenu.add([theUILang.peerAdd]);
   		}
   		else
   		{
			theContextMenu.add([CMENU_SEL, theUILang.Torrents + ": 1", () => theWebUI.trtDeselect()]);
			theContextMenu.add([CMENU_SEP]);
			theContextMenu.add([theUILang.Start, this.isTorrentCommandEnabled("start",id) ? () => theWebUI.start() : null]);
			theContextMenu.add([theUILang.Pause, (this.isTorrentCommandEnabled("pause",id) || this.isTorrentCommandEnabled("unpause",id)) ? () => theWebUI.pause() : null]);
			theContextMenu.add([theUILang.Stop, this.isTorrentCommandEnabled("stop",id) ? () => theWebUI.stop() : null]);
			theContextMenu.add([theUILang.Force_recheck, this.isTorrentCommandEnabled("recheck",id) ? () => theWebUI.recheck() : null]);
			theContextMenu.add([theUILang.peerAdd,
				(!this.isTorrentCommandEnabled("start",id) &&
				this.isTorrentCommandEnabled("addpeer",id) &&
				$type(this.torrents[id]) &&
				(this.torrents[id].private==0) && (theWebUI.systemInfo.rTorrent.iVersion>=0x804)) ?
				() => theDialogManager.show('padd')	: null]);
		}
		theContextMenu.add([theUILang.Recreate_files, this.isTorrentCommandEnabled("recreate",id) ? () => theWebUI.recreate() : null]);
		if(theWebUI.systemInfo.rTorrent.iVersion>=0x809)
			theContextMenu.add([theUILang.updateTracker, this.isTorrentCommandEnabled("updateTracker",id) ? () => theWebUI.updateTracker() : null]);
   		theContextMenu.add([CMENU_SEP]);
   		var _bf = [];
		_bf.push([theUILang.New_label, (table.selCount > 1) || this.isTorrentCommandEnabled("setlabel",id) ? () => theWebUI.newLabel() : null]);
		_bf.push([theUILang.Remove_label, (table.selCount > 1) || this.isTorrentCommandEnabled("setlabel",id) ? () => theWebUI.removeLabel() : null]);
		// Renaming acts on the whole label, so it is offered, with the label's
		// name, only when every selected torrent carries that same label.
		const sharedLabel = this.selectedTorrentsLabel();
		if(sharedLabel)
			_bf.push([theUILang.RenameLabelNamed.replace("{label}", () => sharedLabel),
				(table.selCount > 1) || this.isTorrentCommandEnabled("setlabel",id) ? () => theWebUI.renameLabelDialog(sharedLabel) : null]);
   		_bf.push([CMENU_SEP]);
		for(const [torrentLabel, info]  of theWebUI.categoryList.torrentLabelTree.torrentLabels)
		{
			const lblText = this.settings["webui.show_label_path_tree"]
				? ('│'.repeat(info.level) + info.path.slice(info.level).join("/"))
				: torrentLabel;
			if((table.selCount == 1) && (this.torrents[id].label == torrentLabel))
				_bf.push([CMENU_SEL, lblText]);
			else
				_bf.push([lblText, (table.selCount > 1) || this.isTorrentCommandEnabled("setlabel",id) ? () => theWebUI.setLabel(torrentLabel) : null]);
		}
   		theContextMenu.add([CMENU_CHILD, theUILang.Labels, _bf]);
   		theContextMenu.add([CMENU_SEP]);
   		var _c0 = [];
		if (table.selCount > 1) {
			_c0.push([theUILang.High_priority, () => theWebUI.perform('dsetprio&v=3')]);
			_c0.push([theUILang.Normal_priority, () => theWebUI.perform('dsetprio&v=2')]);
			_c0.push([theUILang.Low_priority,  () => theWebUI.perform('dsetprio&v=1')]);
			_c0.push([theUILang.Dont_download,  () => theWebUI.perform('dsetprio&v=0')]);
		} else {
			var p = this.torrents[id].priority;
			_c0.push([theUILang.High_priority, (p==3) || !this.isTorrentCommandEnabled("dsetprio",id) ? null : () => theWebUI.perform('dsetprio&v=3')]);
			_c0.push([theUILang.Normal_priority, (p==2 || !this.isTorrentCommandEnabled("dsetprio",id)) ? null : () => theWebUI.perform('dsetprio&v=2')]);
			_c0.push([theUILang.Low_priority,  (p==1) || !this.isTorrentCommandEnabled("dsetprio",id) ? null : () => theWebUI.perform('dsetprio&v=1')]);
			_c0.push([theUILang.Dont_download, (p==0) || !this.isTorrentCommandEnabled("dsetprio",id) ? null : () => theWebUI.perform('dsetprio&v=0')]);
		}
		theContextMenu.add([CMENU_CHILD, theUILang.Priority, _c0]);
		theContextMenu.add([CMENU_SEP]);
		theContextMenu.add([
			theUILang.Remove,
			(table.selCount > 1) || this.isTorrentCommandEnabled("remove", id)
				? () => theWebUI.removeTorrent()
				: null,
		]);
		theContextMenu.add([CMENU_SEP]);
		if ((table.selCount > 1) || !this.isTorrentCommandEnabled("setprops",id))
			theContextMenu.add([theUILang.Properties]);
		else
			theContextMenu.add([theUILang.Properties, () => theWebUI.showProperties(id)]);
	},

	/**
	 * Perform a command on the backend.
	 * @param {string} cmd Command to be performed.
	 */
	perform: function(cmd) {
		if (cmd === "pause") {
			var hp = this.getHashes("unpause");
			if (hp != "")
				this.request("?action=unpause" + hp);
		}
		var h = this.getHashes(cmd);
		if (h !== "") {
			if ((cmd.indexOf("remove") === 0) && (h.indexOf(this.dID) > -1)) {
				this.dID = "";
				this.clearDetails();
			}
			this.getTorrents(cmd + h + "&list=1");
		}
	},

	/**
	 * Check if an action is enabled to be performed on
	 * a torrent specified by the torrent's hash.
	 * @param {string} act Action to be checked.
	 * @param {string} hash Hash of the torrent to be checked.
	 * @returns {boolean}
	 */
	isTorrentCommandEnabled: function(act, hash) {
		const status = this.torrents[hash].state;
		switch (act) {
			case "start": {
				return (!(status & dStatus.started) || (status & dStatus.paused) && !(status & dStatus.checking) && !(status & dStatus.hashing));
			}
			case "pause": {
				return ((status & dStatus.started) && !(status & dStatus.paused) && !(status & dStatus.checking) && !(status & dStatus.hashing));
			}
			case "unpause": {
				return ((status & dStatus.paused) && !(status & dStatus.checking) && !(status & dStatus.hashing));
			}
			case "stop": {
				return ((status & dStatus.started) || (status & dStatus.hashing) || (status & dStatus.checking));
			}
			case "recheck": {
				return !(status & dStatus.checking) && !(status & dStatus.hashing);
			}
			default: {
				return true;
			}
		}
	},

	/**
	 *
	 * @param {string} act
	 * @returns {string} Query string of hashes of selected torrents.
	 */
	getHashes: function(act) {
		const pos = act.indexOf('&');
		if (pos >= 0)
			act = act.substring(0, pos);
		return Object.entries(this.getTable("trt").rowSel)
			.filter(([hash, isSelected]) => (isSelected && this.isTorrentCommandEnabled(act, hash)))
			.reduce((acc, curr) => (acc + "&hash=" + curr[0]), "");
	},

	start: function()
	{
		this.perform("start");
	},

	pause: function()
	{
   		this.perform("pause");
   	},

	stop: function()
	{
   		this.perform("stop");
   	},

   	updateTracker: function()
	{
   		this.perform("updateTracker");
   	},

	/**
	 * Remove selected torrent(s), **without** confirmation.
	 */
	remove: function() {
		this.perform("remove");
	},

	/**
	 * Remove selected torrent(s). Will confirm before taking action
	 * if the option is enabled in the settings.
	 */
	removeTorrent: function() {
		const table = this.getTable("trt");
		if ((table.selCount > 1) ||
			((table.selCount === 1) && this.isTorrentCommandEnabled("remove", table.getFirstSelected()))) {
			if (this.settings["webui.confirm_when_deleting"]) {
				askYesNo(
					theUILang.Remove_torrents,
					theUILang.Rem_torrents_prompt,
					() => this.perform("remove"),
				);
			} else
				this.perform("remove");
		}
	},

	doRemove: function() {
		this.perform(this.delmode);
	},

	recheck: function()
	{
		this.perform("recheck");
   	},

   	recreate: function()
	{
		this.perform("createqueued");
   	},

	listRequestFailed: function(status,text,state)
	{
		this.error(status,text,state);
		if(this.settings["webui.retry_on_error"])
			this.setInterval( iv(this.settings["webui.retry_on_error"])*1000 );
	},

	getTorrents: function(qs)
	{
		if(this.updTimer)
			window.clearTimeout(this.updTimer);
		this.timer.start();
		if(qs != "list=1")
			qs = "action=" + qs;
		this.requestWithTimeout("?" + qs + "&getmsg=1", [this.receiveTorrents, this],
			function()
			{
	   			theWebUI.timeout();
				theWebUI.setInterval();
		   	},
			function(status,text,state)
			{
				// A failed list request alone does not establish whether rTorrent is
				// running. Only the state the answer named does, and it is carried
				// through to error() below.
				theWebUI.listRequestFailed(status,text,state);
		   	});
   	},

	fillAdditionalTorrentsCols: function(hash,cols)
	{
		return(cols);
	},

	updateAdditionalTorrentsCols: function(hash)
	{
	},

	/**
	 * @typedef {Object} WebUITorrent
	 * @property {string} name
	 * @property {string} label
	 * @property {number} dl
	 * @property {number} ul
	 * @property {StatusIcon} status
	 * @property {StatusMask} state
	 * @property {number} done - number between 0..1000
	 * @property {number} size
	 */

	torrentListValid: function(data)
	{
		// A 204 response reaches here as an empty string through getResponse().
		return(!!data && !!data.torrents && (typeof data.torrents === "object")
			&& !Array.isArray(data.torrents));
	},

	/**
	 * Where a torrent list from the server enters the interface.
	 *
	 * addTorrents is an extension point: plugins replace it with a wrapper that
	 * annotates the torrents on their way through, and the wrapper reads
	 * data.torrents to do it. A container that is not one therefore has to be
	 * refused ahead of that chain rather than inside the function it wraps.
	 *
	 * @param {Object} data
	 * @param {Object.<string, WebUITorrent>} data.torrents
	 */
	receiveTorrents: function(data)
	{
		if(!this.torrentListValid(data))
		{
			this.listRequestFailed("Invalid torrent list response", "Missing torrents");
			return;
		}
		this.addTorrents(data);
	},

	/**
	 * @param {Object} data
	 * @param {Object.<string, WebUITorrent>} data.torrents
	 */
	addTorrents: function(data)
	{
		if(!this.torrentListValid(data))
		{
			this.listRequestFailed("Invalid torrent list response", "Missing torrents");
			return;
		}
		if(!theWebUI.systemInfo.rTorrent.started)
		{
			noty(theUILang.linkTorTorrentRestored,'success');
			theWebUI.systemInfo.rTorrent.started = true;
		}

		const table = this.getTable("trt");
		// be lazy with DOM updates while adding torrents in the background
		table.setLazy(true);

		const dataTorrents = data.torrents;
		data = null;

		let statistic = this.categoryList.statistic.empty();
		const torrentHashes = Object.keys(dataTorrents);
		const isFirstLoad = this.firstLoad;

		const addTask = this.taskAddTorrents.reset();
		const iterMethod = typeof addTask.forEach === "function" ? "forEach" : "map";
		addTask[iterMethod](torrentHashes, (hash) => {
				const torrent = dataTorrents[hash];
				const sInfo = this.getStatusIcon(torrent);
				torrent.status = sInfo[1];
				// Accumulate into view category list
				statistic.scan(hash, torrent);
				// Update torrent table
				table.setRowById(torrent, hash, sInfo[0], null);
			})
			.enqueueFunc(() => {
				if (theWebUI.dID && !(theWebUI.dID in dataTorrents)) {
					const staleDetailsHash = theWebUI.dID;
					delete theWebUI.files[staleDetailsHash];
					delete theWebUI.dirs[staleDetailsHash];
					delete theWebUI.peers[staleDetailsHash];
					delete theWebUI.trackers[staleDetailsHash];
					theWebUI.dID = "";
					theWebUI.clearDetails();
				}

				// update details page
				const detailsTorrent = dataTorrents[theWebUI.dID];
				const oldDetailsTorrent = this.torrents[theWebUI.dID];
				if(theWebUI.activeView === 'FileList' &&
				   detailsTorrent &&
				   detailsTorrent.downloaded !== oldDetailsTorrent?.downloaded)
					theWebUI.updateFiles(theWebUI.dID);

				if (theWebUI.activeView === 'TrackerList' ||
					(theWebUI.activeView === 'gcont' && this.settings['webui.show_dets'] &&
						theWebUI.systemInfo.rTorrent.trackerStatusCommands?.length))
					theWebUI.updateTrackers(theWebUI.dID);

				if(theWebUI.activeView === 'PeerList')
					theWebUI.updatePeers(theWebUI.dID);

				const prevTorrents = this.torrents;
				const prevEmpty = isFirstLoad && Object.keys(prevTorrents).length === 0;
				// Cleanup removed torrents
				if (!prevEmpty) {
					for (const hash in prevTorrents) {
						if (!(hash in dataTorrents)) {
							delete theWebUI.files[hash];
							delete theWebUI.dirs[hash];
							delete theWebUI.peers[hash];
							delete theWebUI.trackers[hash];
							table.removeRow(hash);
						}
					}
				}
				const newHashes = prevEmpty
					? torrentHashes
					: torrentHashes.filter(hash => !(hash in prevTorrents));
				// Assign new torrent data
				this.torrents = dataTorrents;
				this.categoryList.statistic = statistic;
				this.setSpeedValues(statistic.upload, statistic.download);

				// Filter torrent table (on firstLoad with no active label filter, all new rows are already enabled)
				const skipFilter = prevEmpty && this.categoryList.selection?.isEmpty?.();
				if (!skipFilter) {
					for (let i = 0; i < torrentHashes.length; i++)
						this.filterByLabel(table, torrentHashes[i]);
				}

				// Fetch additional data
				this.getAllTrackers(newHashes);
				this.getTotal();
				if (this.settings['webui.show_open_status'])
					this.getOpenStatus();

				// set timeout for next update
				this.setInterval();

				if (this.firstLoad) {
					// On initial load, #cover hides the page; flush synchronously before setLazy(false)
					if (typeof table.syncDOM === "function")
						table.syncDOM();
					table.setLazy(false);
					if (this.taskAddTorrentsAnimateHandleId)
						cancelAnimationFrame(this.taskAddTorrentsAnimateHandleId);
					this.categoryList.syncAfterScan();
					this.updateViewRows(table);
					this.loadTorrents();
				} else {
					table.setLazy(false);
					if (this.taskAddTorrentsAnimateHandleId)
						cancelAnimationFrame(this.taskAddTorrentsAnimateHandleId);
					const nextAFrame = () => new Promise((resolve) =>
						this.taskAddTorrentsAnimateHandleId = requestAnimationFrame(() => {
							this.taskAddTorrentsAnimateHandleId = 0;
							resolve();
						}));
					const domUpdates = async () => {
						// update state, custom, and teg labels
						await nextAFrame();
						this.categoryList.syncAfterScan();
						await nextAFrame();
						this.updateViewRows(table);
						this.loadTorrents();
					};
					domUpdates();
				}
			})
			.run(this.firstLoad)
			.catch(reason => {
				if (reason !== 'reset') {
					console.error(reason);
				}
			});
	},


	updateViewRows: function(table)
	{
		let viewSize = 0;
		const isTrt = table === this.getTable('trt');
		if (isTrt && table.viewRows === table.rows && this.categoryList?.statistic) {
			viewSize = this.categoryList.statistic.size;
		} else if (isTrt && this.categoryList?.statistic && this.categoryList?.selection) {
			// O(1) fast path when exactly one panel has one selected label
			const active = this.categoryList.selection.activeLabelIds;
			let activePanel = null, activeLabel = null, singleBucket = true;
			for (const pId in active) {
				const sz = active[pId].size;
				if (sz > 1 || (sz === 1 && activePanel !== null)) {
					singleBucket = false;
					break;
				}
				if (sz === 1) {
					activePanel = pId;
					activeLabel = active[pId].values().next().value;
				}
			}
			if (singleBucket && activePanel !== null) {
				viewSize = this.categoryList.statistic.lookup(activePanel, activeLabel).size;
			} else if (table.rowIDs && table.rowdata && typeof table.getColById === "function") {
				const col = table.getColById('size');
				const rowIDs = table.rowIDs;
				const rowdata = table.rowdata;
				for (let i = 0, len = rowIDs.length; i < len; i++) {
					const row = rowdata[rowIDs[i]];
					if (row && row.enabled) {
						const s = row.data[col];
						viewSize += (typeof s === "number") ? s : iv(s);
					}
				}
			}
		} else if (table.rowIDs && table.rowdata && typeof table.getColById === "function") {
			const col = table.getColById('size');
			const rowIDs = table.rowIDs;
			const rowdata = table.rowdata;
			for (let i = 0, len = rowIDs.length; i < len; i++) {
				const row = rowdata[rowIDs[i]];
				if (row && row.enabled) {
					const s = row.data[col];
					viewSize += (typeof s === "number") ? s : iv(s);
				}
			}
		} else {
			viewSize = table
				.getAllEnabledValuesById('size')
				.reduce((total, size) => total + iv(size), 0);
		}
		$('#viewrows').text(table.viewRows + '/' + table.rows);
		$('#viewrows_size').text(theConverter.bytes(viewSize, 'table'));
	},

	setSpeedValues: function(tul,tdl)
	{
		this.speedGraph.addData(tul,tdl);
		this.total.speedDL = tdl;
		this.total.speedUL = tul;
	},

	loadTorrents: function()
	{
		if(this.firstLoad)
		{
			this.firstLoad = false;
			const catList = $$('CatList');
			if (catList.pendingStyleLoad) {
				catList.addEventListener(
					'style-load',
					() => this.show(),
					{ once: true }
				);
			} else {
				this.show();
			}
		}
		this.updateDetails();
   	},

   	getTotal: function()
	{
	        this.request("?action=gettotal",[this.addTotal, this]);
	},

   	addTotal: function( d )
	{
	        $.extend(this.total,d);
	},

	getOpenStatus: function()
	{
		if (this.systemInfo.rTorrent.iVersion >= 0x907)
			this.request("?action=getopen", [this.addOpenStatus, this]);
	},

	addOpenStatus: function(stopen)
	{
		Object.assign(this.stopen, stopen);
	},

	/**
	 * @typedef {array.<string>} StatusIcon
	 * first element: icon nameDevelop
	 * second element: localized status
	 */

	/**
	 * @param {WebUITorrent} torrent
	 * @returns {StatusIcon}
	 */
	getStatusIcon: function(torrent)
	{
		var state = torrent.state;
		var completed = torrent.done;
		// rTorrent calls a download complete only when every chunk of the torrent
		// is on disk, so a download whose deselected files own at least one chunk
		// outright never gets there -- those chunks are never fetched.
		// d.is_partially_done says every selected chunk is on disk -- true for a
		// fully downloaded torrent as well, hence the percentage test -- and that
		// is treated as complete wherever the status acts as a category. The
		// percentage keeps counting the whole torrent, which is what is on disk.
		var partial = (completed < 1000) && (torrent.partially_done == 1);
		var icon = "", status = "";
		if(state & dStatus.checking)
		{
			icon = "Status_Checking";
			status = theUILang.Checking;
		}
		else
		if(state & dStatus.hashing)
		{
			icon = "Status_Queued_Up";
			status = theUILang.Queued;
		}
		else
		{
			if(state & dStatus.started)
			{
				if(state & dStatus.paused)
				{
					icon = "Status_Paused";
					status = theUILang.Pausing;
				}
				else
				{
					icon = ((completed == 1000) || partial) ? "Status_Up" : "Status_Down";
					status = (completed == 1000) ? theUILang.Seeding :
						(partial ? theUILang.PartialSeed : theUILang.Downloading);
				}
			}
		}
		if(state & dStatus.error)
		{
			if(icon=="Status_Down")
				icon = "Status_Error_Down";
			else
			if(icon=="Status_Up")
				icon = "Status_Error_Up";
			else
				icon = "Status_Error";
		}
		if(((completed == 1000) || partial) && (status == ""))
		{
			if(icon=="")
				icon = "Status_Completed";
			status = theUILang.Finished;
		}
		if((completed < 1000) && (status == ""))
		{
			if(icon=="")
				icon = "Status_Incompleted";
			status = theUILang.Stopped;
		}
		const cache = this._statusIconCache || (this._statusIconCache = Object.create(null));
		const key = icon + "|" + status;
		let pair = cache[key];
		if (!pair) {
			pair = [icon, status];
			cache[key] = pair;
		}
		return pair;
	},

//
// labels
//
	labelContextMenu: function(e)
	{
		const table = theWebUI.contextMenuTable(e.panelId, e.labelId);
		if (e.rightClick)
		{
			table.clearSelection();
		}
		if (!(e.rightClick && theWebUI.categoryList.selectionActive(e.panelId, e.labelId))) {
			theWebUI.categoryList.switchLabel(e.panelId, e.labelId, e.metaKey, e.shiftKey);
		}
		if (e.rightClick)
		{
			table.fillSelection();
			const id = table.getFirstSelected();
			const entries = theWebUI.categoryList.contextMenuEntries(e.panelId, e.labelId);
			if (!(entries && (id || entries.length)))
			{
				theContextMenu.hide();
				return false;
			}
			// show a context menu
			if (id) {
				theWebUI.createMenu(null, id);
				if (entries.length) {
					theContextMenu.add([CMENU_SEP]);
				}
			} else {
				theContextMenu.clear();
			}
			for (const entry of entries) {
				theContextMenu.add(entry);
			}
			theContextMenu.show(e.clientX,e.clientY);
		}
		return(e.fromTextCtrl);
	},

	contextMenuTable: function(panelId, labelId) {
		return theWebUI.getTable('trt');
	},

	setTeg: function(str) {
		this.categoryList.addTextSearch(str);
	},

	sizeDecimalPlaces: function(context, unit) {
		const key = context + '.' + unit;
		if (this._sizeDecimalCache && key in this._sizeDecimalCache)
			return this._sizeDecimalCache[key];
		let n = parseInt(this.settings['webui.size_decimal_places.'+key]);
		n = isNaN(n) ? parseInt(this.settings['webui.size_decimal_places.'+context+'.default']) : n;
		const res = isNaN(n) ? (context === 'other' ? 0 : this.sizeDecimalPlaces('other', unit)) : n;
		if (!this._sizeDecimalCache)
			this._sizeDecimalCache = Object.create(null);
		this._sizeDecimalCache[key] = res;
		return res;
	},

	/**
	 *
	 * @param {string} lbl - label
	 */
	setLabel: function(lbl)
	{
		var req = '';
   		var sr = this.getTable("trt").rowSel;
   		for(var k in sr)
   		{
      			if(sr[k] && (this.torrents[k].label != lbl))
      				req += ("&hash=" + k + "&s=label&v=" + encodeURIComponent(lbl));
		}
		if(req.length>0)
			this.request("?action=setlabel"+req+"&list=1",[this.receiveTorrents, this]);
	},

	removeLabel: function()
	{
	        this.setLabel("");
   	},

	newLabel: function()
	{
		if (theDialogManager.ensure)
			theDialogManager.ensure("dlgLabel");
		var table = this.getTable("trt");
		var s = theUILang.newLabel;
		if(table.selCount == 1)
      		{
      		        var k = table.getFirstSelected();
			var lbl = this.torrents[k].label;
			if(lbl != "")
				s = this.torrents[k].label;
		}
		$("#txtLabel").val(s);
		theDialogManager.show("dlgLabel");
	},

	createLabel: function()
	{
   		var lbl = $("#txtLabel").val().trim();
		lbl = lbl.replace(/"/g, "'");
   		if(lbl != "")
		{
	   		var sr = this.getTable("trt").rowSel;
			var req = "";
			for(var k in sr)
			{
      				if(sr[k] && (this.torrents[k].label != lbl))
	         			req+=("&hash=" + k + "&s=label&v=" + encodeURIComponent(lbl));
	         	}
			if(req.length>0)
				this.request("?action=setlabel"+req+"&list=1",[this.receiveTorrents, this]);
		}
	},

	/**
	 * @returns {string} The label every selected torrent carries, or "" when
	 * they carry none or different ones.
	 */
	selectedTorrentsLabel: function()
	{
		const sr = this.getTable("trt").rowSel;
		let label = null;
		for(const hash in sr)
		{
			if(!sr[hash])
				continue;
			if(label === null)
				label = this.torrents[hash].label;
			else if(this.torrents[hash].label !== label)
				return "";
		}
		return label ?? "";
	},

	renameLabelDialog: function(label)
	{
		if (theDialogManager.ensure)
			theDialogManager.ensure("dlgRenameLabel");
		$("#txtRenameLabel").val(label).data({label});
		theDialogManager.show("dlgRenameLabel");
	},

	/**
	 * Give every torrent that carries a label another one, in one request.
	 * The torrents are taken from the whole list, not from the table, so that
	 * none is missed because a state or a search hides it. A name that another
	 * label already has merges the two.
	 * @param {string} from - the label to rename
	 * @param {string} to - its new name, cleaned up as createLabel does
	 */
	renameLabel: function(from, to)
	{
		to = to.trim().replace(/"/g, "'");
		if((to == "") || (to == from))
			return;
		let req = "";
		for(const hash in this.torrents)
		{
			if(this.torrents[hash].label == from)
				req += ("&hash=" + hash + "&s=label&v=" + encodeURIComponent(to));
		}
		if(req.length>0)
			this.request("?action=setlabel"+req+"&list=1",[function(data)
			{
				// The list that comes back has the new name and no longer the
				// old one. If the old one is the label shown in the panel, show
				// the new one rather than let the panel fall back to "All".
				// Done here, not before the request: a periodic list still
				// without the new name would take it out of the selection.
				const categoryList = this.categoryList;
				if((categoryList.selection.count("plabel") == 1) &&
					categoryList.selectionActive("plabel", "clabel__" + from))
					categoryList.switchLabel("plabel", "clabel__" + to);
				this.receiveTorrents(data);
			}, this]);
	},


	filterTorrentTable: function() {
		var table = this.getTable("trt");
		table.pendingSync.scrollTo = 0;
		if (typeof table.applyFilter === "function" && typeof this.categoryList.buildFilterMatcher === "function") {
			table.applyFilter(this.categoryList.buildFilterMatcher());
		} else {
			table.setLazy(true);
			for(const hash in this.torrents)
				this.filterByLabel(table, hash);
			table.syncDOMHandlers.lazy = false;
		}
		table.clearSelection();
		table.syncDOM();
		if(this.dID != "")
		{
			this.dID = "";
			this.clearDetails();
		}
		this.updateViewRows(table);
	},

	filterByLabel: function(table, sId)
	{
		if(this.categoryList.selected(sId))
			table.unhideRow(sId);
		else
			table.hideRow(sId);
	},

//
// properties
//

   	showProperties: function(k)
	{
   		this.pID = k;
   		this.request("?action=getprops&hash=" + k, [this.loadProperties, this]);
   	},

	loadProperties: function(data)
	{
		$.extend(this.props, data);
   		this.updateProperties();
   	},

	updateProperties: function()
	{
   		var props = this.props[this.pID];
   		$("#prop-ulslots").val( props.ulslots );
   		$("#prop-peers_min").val( props.peers_min );
   		$("#prop-peers_max").val( props.peers_max );
   		$("#prop-tracker_numwant").val( props.tracker_numwant );
   		if(props.pex ==- 1)
		{
   		        $("#prop-pex").prop("checked",false).prop("disabled",true);
			$("#lbl_prop-pex").addClass("disabled");
		}
   		else
   		{
   			$("#prop-pex").prop("checked",(props.pex==1)).prop("disabled",false).removeClass("disabled");
			$("#lbl_prop-pex").removeClass("disabled");
		}
		o = $$("prop-superseed");
		if(this.torrents[this.pID].done==1000)
		{
		        $("#prop-superseed").prop("disabled",false);
      			$("#lbl_prop-superseed").removeClass("disabled");
		}
		else
		{
		        $("#prop-superseed").prop("disabled",true);
      			$("#lbl_prop-superseed").addClass("disabled");
     		}
     		$("#prop-superseed").prop("checked",(props.superseed==1));
   		theDialogManager.show("dlgProps");
   	},

	setProperties: function()
	{
   		theDialogManager.hide("dlgProps");
   		var req = '';
   		for(var k in this.props[this.pID])
   		{
      			var v = this.props[this.pID][k];
			var o = $("#prop-" + k);
      			var nv = o.is("input:checkbox") ? o.is(":checked")+0 : o.val()
      			if((k == "hash") || ((k == "pex") && (v ==- 1)))
         			continue;
      			if(v != nv)
      			{
				this.props[this.pID][k] = nv;
      				req+=("&s=" + k + "&v=" + nv);
   			}
		}
         	if(req.length>0)
	       		this.request("?action=setprops&hash=" + this.pID + req);
        },

//
// details
//

	showDetails: function(hash, noSwitch)
	{
   		if(!noSwitch)
      			theTabs.show("gcont");
   		this.dID = hash;
   		this.getFiles(hash);
 		this.getTrackers(hash);
		this.getPeers(hash);
   		if(!noSwitch && !theWebUI.settings["webui.show_dets"])
   		{
			$("#tdetails").show();
      			theWebUI.settings["webui.show_dets"] = true;
      			theWebUI.resize();
      			theWebUI.save();
      		}
   		this.updateDetails();
   	},

        clearDetails: function()
	{
		$(".det").text("");
		this.trackerRequest = null;
		$("#tu, #tu-label, #ts, #ts-label").removeAttr("title");
		this.getTable("fls").clearRows();
		this.getTable("trk").clearRows();
		this.getTable("prs").clearRows();
	},

	updateDetails: function()
	{
   		if((this.dID != "") && this.torrents[this.dID])
   		{
	   		var d = this.torrents[this.dID];
                        $("#dl").text(theConverter.bytes(d.downloaded,'details'));
			$("#ul").text(theConverter.bytes(d.uploaded,'details'));
			$("#ra").html( (d.ratio ==- 1) ? "&#8734;" : theConverter.round(d.ratio/1000,3));
			$("#us").text(theConverter.speed(d.ul));
			$("#ds").text(theConverter.speed(d.dl));
			$("#rm").html((d.eta ==- 1) ? "&#8734;" : theConverter.time(d.eta));
			$("#se").text(d.seeds_actual + " " + theUILang.of + " " + d.seeds_all + " " + theUILang.connected);
			$("#pe").text(d.peers_actual + " " + theUILang.of + " " + d.peers_all + " " + theUILang.connected);
			$("#et").text(theConverter.time(Math.floor((new Date().getTime()-theWebUI.deltaTime)/1000-iv(d.state_changed)),true));
			$("#wa").text(theConverter.bytes(d.skip_total, 'details'));
	        	$("#bf").text(d.base_path);
	        	$("#co").text(theConverter.date(iv(d.created)));
			const trackers = this.trackers[this.dID] ?? [];
			$("#tu").text(trackers.length ? (trackers[0].name  + (trackers.length > 1 ? ` ${theUILang.of} ${d.tracker_size}` : '')) : `${d.tracker_size}`);
	        	$("#hs").text(this.dID.substring(0,40));
			if (d.msg)
				$("#ts").html(getClickableTrackerStatus(d.msg));
			else
				$("#ts").text(this.trackerSummary(trackers));
			const lines = trackers.map((trk) => trk.status ? trk.name + " — " + trk.status : trk.name);
			$("#tu, #tu-label").attr("title", lines.join("\n") || null);
			$("#ts, #ts-label").attr("title", [d.msg, ...lines].filter(Boolean).join("\n") || null);
			$("#cmt").empty().append(linkifyToNodes(d.comment));
			$("#dsk").text((d.free_diskspace=='0') ? '' : theConverter.bytes(d.free_diskspace,'details'));
		}
	},

	// rTorrent clears d.message after every successful announce, so the
	// General tab falls back to the announce states of the selected torrent's
	// trackers. Disabled trackers and the DHT pseudo-tracker are not counted.
	trackerSummary: function(trackers)
	{
		if (!trackers.some((trk) => trk.state))
			return "";
		const real = trackers.filter((trk) => theFormatter.trackerType(trk.type) !== "dht");
		const counted = real.filter((trk) => trk.state !== "disabled");
		if (!counted.length)
			return real.length ? theUILang.Disabled : "";
		for (const [state, text] of [
			["error", theUILang.trkFailedSummary],
			["warning", theUILang.trkWarningSummary],
			["working", theUILang.trkWorkingSummary],
		]) {
			const count = counted.filter((trk) => trk.state === state).length;
			if (count)
				return text.replace("%1", count).replace("%2", counted.length);
		}
		return theUILang.trkNotAnnounced;
	},

//
// service
//

	getTable: function(prefix)
	{
		return($type(this.tables[prefix]) ? this.tables[prefix].obj : null);
	},

	updateStatus: function()
	{
	        var self = theWebUI;
		var ul = theConverter.speed(self.total.speedUL);
		var dl = theConverter.speed(self.total.speedDL);
		var newTitle = '';
		if(theWebUI.settings["webui.speedintitle"])
		{
			if(ul.length)
				newTitle+=('↑'+ul+' ');
			if(dl.length)
				newTitle+=('↓'+dl+' ');
		}
		newTitle+="ruTorrent v"+self.version;
		if(document.title!=newTitle)
			document.title = newTitle;
	        $("#stup_speed").text(ul);
	        $("#stup_limit").text((self.total.rateUL>0 && self.total.rateUL<327625*1024) ? theConverter.speed(self.total.rateUL) : theUILang.no);
	        $("#stup_total").text(theConverter.bytes(self.total.UL));
	        $("#stdown_speed").text(dl);
	        $("#stdown_limit").text((self.total.rateDL>0 && self.total.rateDL<327625*1024) ? theConverter.speed(self.total.rateDL) : theUILang.no);
	        $("#stdown_total").text(theConverter.bytes(self.total.DL));

		if (self.settings['webui.show_open_status']
			&& 'systemInfo' in self
			&& self.systemInfo.rTorrent.iVersion >= 0x907) {
			for (const opnType of ['http', 'sock', 'fd']) {
				const ele = $($$('stopen_'+opnType+'_count'));
				if (self.stopen[opnType] > -1)
					ele.text(self.stopen[opnType] + ' ' + opnType).show();
				else
					ele.hide()
			}
			$("#st_fd").show();
		} else {
			$("#st_fd").hide();
		}
	},

	setDLRate: function(spd)
	{
		this.request("?action=setdlrate&s="+spd,[this.getTotal, this]);
	},

	setULRate: function(spd)
	{
		this.request("?action=setulrate&s="+spd,[this.getTotal, this]);
	},

	downRateMenu: function(e)
	{
	        if(e.which==3)
	        {
	                theContextMenu.clear();
	                var speeds=theWebUI.settings["webui.speedlistdl"].split(",");
	                if(theWebUI.total.rateDL<=0 || theWebUI.total.rateDL>=327625*1024)
				theContextMenu.add([CMENU_SEL,theUILang.unlimited,() => theWebUI.setDLRate(327625*1024)]);
			else
		                theContextMenu.add([theUILang.unlimited,() => theWebUI.setDLRate(327625*1024)]);
			theContextMenu.add([CMENU_SEP]);
	                for(var i=0; i<speeds.length; i++)
	                {
				const spd = iv(speeds[i])*1024;
		                if(theWebUI.total.rateDL==spd)
					theContextMenu.add([CMENU_SEL,theConverter.speed(spd),() => theWebUI.setDLRate(spd)]);
				else
					theContextMenu.add([theConverter.speed(spd),() => theWebUI.setDLRate(spd)]);
			}
			theContextMenu.show(e.clientX,e.clientY);
		}
		return(false);
	},

	upRateMenu: function(e)
	{
	        if(e.which==3)
	        {
	                theContextMenu.clear();
	                var speeds=theWebUI.settings["webui.speedlistul"].split(",");
	                if(theWebUI.total.rateUL<=0 || theWebUI.total.rateUL>=327625*1024)
				theContextMenu.add([CMENU_SEL,theUILang.unlimited,() => theWebUI.setULRate(327625*1024)]);
			else
		                theContextMenu.add([theUILang.unlimited,() => theWebUI.setULRate(327625*1024)]);
			theContextMenu.add([CMENU_SEP]);
	                for(var i=0; i<speeds.length; i++)
	                {
				const spd = iv(speeds[i])*1024;
		                if(theWebUI.total.rateUL==spd)
					theContextMenu.add([CMENU_SEL,theConverter.speed(spd),() => theWebUI.setULRate(spd)]);
				else
					theContextMenu.add([theConverter.speed(spd),() => theWebUI.setULRate(spd)]);
			}
			theContextMenu.show(e.clientX,e.clientY);
		}
		return(false);
	},

	resizeLeft: function(w) {
		if (!w)
			return;
		const offcanvas = $("#offcanvas-sidepanel");
		if (theWebUI.settings["webui.side_panel_min_width"]) {
			w = Math.max(w, ir(theWebUI.settings["webui.side_panel_min_width"]));
		}
		if (theWebUI.settings["webui.side_panel_max_width_percent"]) {
			w = Math.min(w, $(window).width() * ir(theWebUI.settings["webui.side_panel_max_width_percent"]) / 100);
		}
		if (offcanvas.css("display") === "none") {
			// Senerio 1: when side panel is toggled off
			$("#HDivider").hide();
		} else {
			// When side panel is toggled on
			if ($(window).width() < 768) {
				// Senerio 2: small screens and below
				offcanvas.css("flex-basis", "");
				$("#HDivider").hide();
			} else {
				// Senerio 3: medium screens and above
				offcanvas.css("flex-basis", w);
				$("#HDivider").show();
			}
		}
		this.resizeGraph();
	},

	resizeTop: function(w, h) {  // TODO: rename function to `function(h)` in v6
		// TODO: remove below in v6
		if (w && h) {
			// backward compatibility for those calling this function name with two parameters
			noty("`theWebUI.resizeTop(w, h)` is deprecated. Please use `theWebUI.resizeTop(h)` instead.");
		}
		if (!w && !h)
			return
		if (w && !h)
			h = w;
		// TODO: remove above in v6
		if (theWebUI.settings["webui.list_table_min_height"]) {
			h = Math.max(h, ir(theWebUI.settings["webui.list_table_min_height"]));
		}
		h = Math.min(h, $("#main-info").height() - 5);
		if ($("#tdetails").css("display") !== "none") {
			$("#list-table").css("flex-basis", h);
			this.resizeGraph();
		} else {
			$("#list-table").css("flex-basis", "100%");
			h = $("#main-info").height();
		}
		const trt = this.getTable("trt");
		if (trt && h > 40) {
			trt._cachedBodyH = h;
			trt._cachedBodyHFromResize = true;
		}
	},

	resizeGraph: function() {
		// Resize graphs in #tdetails
		const tdcont = $("#tdcont");
		this.speedGraph.resize(tdcont.width(), tdcont.height());
	},

	resize: function() {
		theWebUI._resizedOnce = true;
		const topHidden = $("#t").css("display") === "none";
		const winH = window.innerHeight || $(window).height();
		if (topHidden) {
			$("#maincont").height(winH - 30); // 25px for #StatusBar, 5px for margin top
		} else {
			$("#maincont").css({height:""});
		}
		const mainEl = document.getElementById("maincont");
		const mainW = mainEl ? mainEl.clientWidth : $("#maincont").width();
		const mainH = mainEl ? mainEl.clientHeight : $("#maincont").height();
		const w = mainW * (1 - theWebUI.settings["webui.hsplit"]) - 5;
		const h = mainH * theWebUI.settings["webui.vsplit"];
		theWebUI.resizeLeft(w);
		theWebUI.resizeTop(null, h);
		// center any open dialog
		theDialogManager.visible.forEach(id => theDialogManager.center(id));
	},

	update: function() {
		if(theWebUI.systemInfo.rTorrent.started || !this.firstLoad)
			theWebUI.getTorrents("list=1");
		else
			theWebUI.show();
	},

	setVSplitter: function() {
		let r = 1 - ($("#tdetails").outerHeight() + 5) / $("#maincont").height();
		r = Math.floor(r * 1000) / 1000;
		if ((theWebUI.settings["webui.vsplit"] !== r) && (r > 0) && (r < 1)) {
			theWebUI.settings["webui.vsplit"] = r;
			this.save();
		}
	},

	setHSplitter: function() {
		let r = 1 - $("#offcanvas-sidepanel").outerWidth() / $("#maincont").width();
		r = Math.floor(r * 1000) / 1000;
		if ((theWebUI.settings["webui.hsplit"] !== r) && (r > 0) && (r < 1)) {
			theWebUI.settings["webui.hsplit"] = r;
			this.save();
		}
	},

	toggleMenu: function() {
		$("#t").toggle();
		this.resize();
	},

	toggleDetails: function() {
		this.settings["webui.show_dets"] = !this.settings["webui.show_dets"];
		$("#tdetails, #VDivider").toggle(this.settings["webui.show_dets"]);
		this.resize();
		this.save();
	},

	toggleCategories: function() {
		if ($(window).width() < 768) {
			// do nothing on mobile displays
			return;
		}
		this.settings["webui.show_cats"] = !this.settings["webui.show_cats"];
		$("#offcanvas-sidepanel, #HDivider").toggle(this.settings["webui.show_cats"]);
		this.resize();
		this.save();
	},

	showAdd: function()
	{
   		theDialogManager.toggle("tadd");
   	},

	startSearch: function(e)
	{
	e.preventDefault();
	$$("query").focus();
	},

	clearSearch: function()
	{
		if($$("query").readOnly)
			return;
		$$("query").value = "";
		theWebUI.updateQuickSearch();
	},

	endSearch: function()
	{
		$$("query").blur();
	},

	updateSearchClear: function()
	{
		$$("query_clear").hidden = ($$("query").value === "" || $$("query").readOnly);
	},

	updateQuickSearch: function()
	{
		theWebUI.updateSearchClear();
		theWebUI.categoryList.setQuickSearch(
			theSearchEngines.current === -1 ? $$("query").value : null
		);
	},

	resetInterval: function()
	{
		this.timer.stop();
		if(this.updTimer)
			window.clearTimeout(this.updTimer);
		this.interval = iv(this.settings["webui.update_interval"]);
		this.updTimer = window.setTimeout(this.update, this.interval);
	},

	setInterval: function( force )
	{
		this.timer.stop();
		if(force)
			this.interval = force;
		else
		if(this.interval ==- 1)
			this.interval = iv(this.settings["webui.update_interval"]) + this.timer.interval * 4;
		else
			this.interval = iv((this.interval + iv(this.settings["webui.update_interval"]) + this.timer.interval * 4) / 2);
		this.updTimer = window.setTimeout(this.update, this.interval);
   	},

	setActiveView: function(id) {
		$("#tooltip").remove();
		this.activeView = id;
		if (this.settings['webui.selected_tab.keep'])
			this.save();
	},

	request: function(qs, onComplite, isASync) {
		this.requestWithTimeout(qs, onComplite, this.timeout, this.error, isASync);
	},

	requestWithTimeout: function(qs, onComplite, onTimeout, onError, isASync) {
		Ajax(qs instanceof rTorrentStub ? qs : this.url + qs, isASync, onComplite, onTimeout, onError, this.settings["webui.reqtimeout"]);
	},

	requestWithoutTimeout: function(qs, onComplite, isASync, onError) {
		Ajax(this.url + qs, isASync, onComplite, null, onError || this.error, -1);
	},

	refreshUILangLabels: function()
	{
		if (typeof theTabs !== "undefined" && theTabs.tabs) {
			theTabs.tabs.gcont = theUILang.General;
			theTabs.tabs.FileList = theUILang.Files;
			theTabs.tabs.TrackerList = theUILang.Trackers;
			theTabs.tabs.PeerList = theUILang.Peers;
			theTabs.tabs.Speed = theUILang.Speed;
			theTabs.tabs.PluginList = theUILang.Plugins;
			theTabs.tabs.lcont = theUILang.Logger;
		}
		const colMaps = {
			trt: { name: "Name", status: "Status", size: "Size", done: "Done", downloaded: "Downloaded", uploaded: "Uploaded", ratio: "Ratio", dl: "DL", ul: "UL", eta: "ETA", label: "Label", peers: "Peers", seeds: "Seeds", priority: "Priority", created: "Created_on", remaining: "Remaining", save_path: "Save_path" },
			fls: { name: "Name", size: "Size", done: "Done", priority: "Priority" },
			trk: { name: "Name", type: "Type", enabled: "Enabled", group: "Group", seeds: "Seeds", peers: "Peers", downloaded: "scrapeDownloaded", last: "scrapeUpdate", interval: "trkInterval", private: "trkPrivate", status: "Status" },
			prs: { name: "Address", version: "ClientVersion", flags: "Flags", done: "Done", downloaded: "Downloaded", uploaded: "Uploaded", dl: "DL", ul: "UL", peerdl: "PeerDL", peerdownloaded: "PeerDownloaded" },
			plg: { name: "plgName", version: "plgVersion", status: "plgStatus", launch: "plgLaunch", author: "plgAuthor", descr: "plgDescr" },
		};
		for (const [tblName, map] of Object.entries(colMaps)) {
			const tbl = this.tables[tblName];
			if (!tbl) continue;
			for (let i = 0; i < tbl.columns.length; i++) {
				const key = map[tbl.columns[i].id];
				if (key && key in theUILang)
					tbl.columns[i].text = theUILang[key];
			}
		}
	},

	bootUI: function()
	{
		if (this._uiBooted) return;
		this._uiBooted = true;
		const boot = () => {
			if (typeof GetActiveLanguage === "function" && GetActiveLanguage() !== "en")
				theWebUI.refreshUILangLabels();
			const modulesPromise = window.__rutorrentModules
				? Promise.resolve(window.__rutorrentModules)
				: Promise.all([
					import('./backgroundtask.js'),
					import('./category-list.js'),
				]);
			makeContent();
			theContextMenu.init();
			theTabs.init();
			theStatusTip.init();
			const finishInit = ([bgModule, catModule]) => {
				theWebUI.taskAddTorrents = new bgModule.BackgroundTask();
				theWebUI.categoryList = createCategoryList(catModule);
				theWebUI.init();
			};
			if (window.__rutorrentModules) {
				finishInit(window.__rutorrentModules);
			} else {
				modulesPromise.then(finishInit);
			}
		};
		if (typeof GetActiveLanguage === "function" && GetActiveLanguage() !== "en" && typeof loadUILang === "function") {
			// jQuery's ready can come before the module script of index.html that
			// loads the language, so whichever runs first starts the load.
			window.__uiLangReady = window.__uiLangReady || new Promise((resolve) => loadUILang(resolve));
			window.__uiLangReady.then(boot);
		} else {
			boot();
		}
	},

	loadDeferredScripts: function()
	{
		if (this._deferredScriptsLoaded) return;
		this._deferredScriptsLoaded = true;
		const v = this.version ? this.version.replace(/\./g, '') : '';
		for (const src of [
			`./js/sanitize.js?v=${v}`,
			`./js/sanitize.config.js?v=${v}`,
		]) {
			const script = document.createElement("script");
			script.src = src;
			script.async = false;
			document.head.appendChild(script);
		}
	},

	show: function()
	{
		const cover = document.getElementById("cover");
		if (cover && cover.style.display !== "none")
		{
			cover.style.display = "none";
			if (!this._resizedOnce)
				setTimeout(theWebUI.resize, 0);
		}
		if (!this._deferredScriptsLoaded && typeof document !== "undefined" && document.head) {
			setTimeout(() => this.loadDeferredScripts(), 0);
		}
	},

   	msg: function(s)
   	{
		$('#loadimg').hide();
    		$("#msg").text(s);
   	},

   	catchErrors: function(toLog)
   	{
		if(toLog)
	   		window.onerror = function(msg, url, line, col, error)
			{
				theWebUI.show();
				noty("JS error: [" + url + " : " + line + "] " + msg,"error");

				if (error != null)
					console.log(msg, "from", error.stack);

				return true;
			}
		else
			window.onerror = function(msg, url, line, col, error)
			{
				msg = "JS error: [" + url + " : " + line + "] " + msg;
				theWebUI.msg(msg);
				log(msg);

				if (error != null)
					console.log(msg, "from", error.stack);

				return true;
			}
   	},

	error: function(status,text,state)
	{
		theWebUI.show();
		// Only an answer that named the daemon unreachable establishes that it is.
		// A refusal, a fault and a local timeout each leave the last confirmed
		// state standing, and the next list that comes back announces its return.
		if(state === "unreachable")
			theWebUI.systemInfo.rTorrent.started = false;
		noty("Bad response from server: ("+status+") "+
			(text ? text : "the server sent no message"),"error");
	},

	timeout: function()
	{
		theWebUI.show();
		if(!theWebUI.settings["webui.ignore_timeouts"])
			noty(theUILang.Request_timed_out,"alert");
	}

};


function createCategoryList(catModule) {
	const catList = $$('CatList');
	const saveViewButton = $$('pview_save_view_button');
	const makeRenameView = () => {
		theDialogManager.make(
			"dlgRenameView",
			theUILang.RenameView,
			[
				$("<div>").addClass("cont").append(
					$("<div>").addClass("row").append(
						$("<div>").addClass("col-12").append(
							$("<input>").attr({type:"text"}).on("focus", (ev) => ev.target.select()),
						),
					),
				),
				$("<div>").addClass("buttons-list").append(
					$("<button>").val("confirm").on("click", () => {
						const inputEl = $("#dlgRenameView input[type=text]");
						categoryList.renameView(inputEl.data("view-id"), inputEl.val())
						theDialogManager.hide('dlgRenameView');
					}).text(theUILang.ok),
					$("<button>").addClass("Cancel").text(theUILang.Cancel),
				),
			],
			true,
		);
	};
	if (theDialogManager.registerLazy)
		theDialogManager.registerLazy("dlgRenameView", makeRenameView);
	else
		makeRenameView();
	const categoryList = new catModule.CategoryList({
		panelAttribs: catList.panelAttribs,
		panelLabelAttribs: catList.panelLabelAttribs,
		syncFn: () => {
			catList.classList.toggle(
				"rightalign-labelsize",
				theWebUI.settings["webui.labelsize_rightalign"]
			);
			catList.classList.toggle(
				"hide-textoverflow",
				!theWebUI.settings["webui.show_label_text_overflow"]
			);
			categoryList.panelAttribs.pview.hidden = !theWebUI.settings["webui.show_view_panel"];
			catList.sync(categoryList.panelLabelAttribs, categoryList.panelAttribs);
			// Enable view save button if view selection is new
			saveViewButton.toggleAttribute('disabled', !categoryList.currentViewIsNew());
		},
		onSelectionChangeFn: () => {
			if (theSearchEngines.current === -1 && !categoryList.quickSearchActive()) {
				const searchField = $$('query');
				if (searchField.value) {
					searchField.blur();
				}
			}
			theWebUI.filterTorrentTable();
		},
		borrowTorrentsFn: () => theWebUI.torrents,
		onConfigChangeFn: () => {
			if (theWebUI._catSaveTimer)
				clearTimeout(theWebUI._catSaveTimer);
			theWebUI._catSaveTimer = setTimeout(() => {
				theWebUI._catSaveTimer = 0;
				theWebUI.save();
			}, 0);
		},
		byteSizeToStringFn: (size) => theConverter.bytes(size, 'catlist'),
		renameViewDialogFn: (viewId, viewName) => {
			theDialogManager.show("dlgRenameView");
			$("#dlgRenameView input[type=text]").val(viewName).data({"view-id":viewId}).trigger("focus");
		},
		dStatus,
		theUILang
	});
	catList.addEventListener('panel-close', ({panelId, closed}) => {
		categoryList.setPanelClosed(panelId, closed, true);
	});
	catList.addEventListener('label-click', theWebUI.labelContextMenu.bind(theWebUI));
	// Bind button to save a new view
	saveViewButton.addEventListener("click", (event) => {
		categoryList.saveNewView();
		event.stopPropagation();
		return false;
	});
	return categoryList;
}

// A title tooltip never opens on a touch screen, so the status bar panes that
// keep their numbers in one -- disk space, CPU load, port status -- read as
// blank when tapped. Show the title in a bubble above the finger instead and
// leave it there until the next tap, so the numbers can be read. Pointer input
// is untouched: touch events do not fire for it, and the browser opens its own
// tooltip on hover.
var theStatusTip =
{
	el: null,
	cell: null,
	observer: null,
	start: null,

	// The status bar scrolls sideways on a narrow screen, so a drag is not a tap.
	MOVE_TOLERANCE: 10,
	GAP: 12,

	init: function()
	{
		$("#StatusBar")
			.on("touchstart", function(e)
			{
				var touch = e.originalEvent.changedTouches[0];
				theStatusTip.start = touch ? {x: touch.clientX, y: touch.clientY} : null;
			})
			.on("touchend", function(e)
			{
				theStatusTip.onTap(e.originalEvent);
			})
			.on("scroll", function()
			{
				theStatusTip.hide();
			});
		$(window).on("resize scroll", function()
		{
			theStatusTip.hide();
		});
	},

	onTap: function(event)
	{
		var touch = event.changedTouches[0];
		var start = this.start;
		this.start = null;
		if(!touch || !start)
			return;
		if((Math.abs(touch.clientX - start.x) > this.MOVE_TOLERANCE) ||
			(Math.abs(touch.clientY - start.y) > this.MOVE_TOLERANCE))
			return;
		var cell = $(touch.target).closest("#StatusBar [title]")[0];
		// A second tap on the same pane closes it, as does a tap on a pane
		// that has nothing to say.
		if(cell && (cell !== this.cell) && cell.getAttribute("title"))
			this.show(cell, touch.clientX);
		else
			this.hide();
	},

	show: function(cell, x)
	{
		this.hide();
		this.cell = cell;
		this.el = $("<div>")
			.addClass("status-tip")
			.attr("role", "tooltip")
			.text(cell.getAttribute("title"))
			.appendTo("body");
		var width = this.el.outerWidth();
		this.el.css(
		{
			left: Math.max(8, Math.min(x - width / 2, window.innerWidth - width - 8)),
			bottom: window.innerHeight - cell.getBoundingClientRect().top + this.GAP
		});
		// Disk space and CPU load rewrite their title every few seconds.
		if(window.MutationObserver)
		{
			this.observer = new MutationObserver(function()
			{
				if(theStatusTip.el)
					theStatusTip.el.text(cell.getAttribute("title"));
			});
			this.observer.observe(cell, {attributes: true, attributeFilter: ["title"]});
		}
		// Closes on the next tap anywhere outside the status bar.
		$(document).on("touchend.statustip", function(e)
		{
			if(!$(e.target).closest("#StatusBar").length)
				theStatusTip.hide();
		});
	},

	hide: function()
	{
		if(this.observer)
		{
			this.observer.disconnect();
			this.observer = null;
		}
		if(this.el)
			this.el.remove();
		this.el = this.cell = null;
		$(document).off("touchend.statustip");
	}
};

window.__bootWebUI = function()
{
	theWebUI.bootUI();
};

$(document).ready(function()
{
	theWebUI.bootUI();
});
