plugin.loadLang();

// Highlight the torrents whose "Finished" duration (the seedingtime column)
// has reached a limit set in the settings, e.g. "1d" or "2w". The limit is a
// webui.* setting, so the core saves and restores it per user.
plugin.highlightAttr = "data-seedingtime-highlight";
plugin.highlightSetting = "webui.seedingtime.highlight";
plugin.highlightUnits = { s: 1, m: 60, h: 3600, d: 86400, w: 604800 };
// What is shaded: the whole row (empty, the default) or only the cell of the
// torrent list column with this id, e.g. "addtime" for 'Added'.
plugin.targetSetting = "webui.seedingtime.highlight_target";
plugin.targetAttr = "data-seedingtime-target";
plugin.targetStyleId = "seedingtime-target-style";

// "30m", "12h", "1d", "2w" -> seconds. A bare number counts days, and
// anything unparsable disables the highlight (0).
plugin.parseDuration = function(value)
{
	const match = /^\s*(\d+)\s*([smhdw]?)\s*$/i.exec(value || "");
	return match ? parseInt(match[1], 10) * plugin.highlightUnits[(match[2] || "d").toLowerCase()] : 0;
};

plugin._cachedHighlightSetting = undefined;
plugin._cachedHighlightLimit = 0;

plugin.highlightLimit = function()
{
	const raw = theWebUI.settings[plugin.highlightSetting];
	if (raw !== plugin._cachedHighlightSetting) {
		plugin._cachedHighlightSetting = raw;
		plugin._cachedHighlightLimit = plugin.parseDuration(raw);
	}
	return plugin._cachedHighlightLimit;
};

// A row attribute, never the class attribute: the table sets the former with
// setAttribute, which would drop the "selected" class of a selected row. The
// value stays defined so that the attribute is also reset when the highlight
// no longer applies. A new object every call: the table keeps the object it
// is given as the row's attributes and later writes into it.

plugin.torrentRowAttr = function(torrent)
{
	const limit = plugin.highlightLimit();
	const seedingtime = torrent ? iv(torrent.seedingtime) : 0;
	return { [plugin.highlightAttr]: (limit && (seedingtime >= limit)) ? "1" : "0" };
};

// The row rule in seedingtime.css stays off while the torrent list carries
// the target attribute; this rule then shades the one column's cells, found
// by the column id every cell has (data-col), wherever the column was moved.
// The colour is the one seedingtime.css declares.
plugin.targetCSS = function(id)
{
	const v = '"' + String(id).replace(/["\\]/g, "\\$&") + '"';
	return `.stable[${plugin.targetAttr}=${v}] tbody tr[${plugin.highlightAttr}="1"]:not(.selected) td[data-col=${v}]` +
		" { box-shadow: inset 0 0 0 100vmax var(--seedingtime-highlight-color) !important; }";
};

// Rows keep their attribute whatever the target, so a change of target only
// rewrites one rule and one attribute of the list: no row is redrawn. The
// list's attribute records what was applied, which makes this cheap enough to
// call for every row that reaches the table.
plugin.applyTarget = function(table)
{
	table = table || theWebUI.getTable("trt");
	const cont = table && table.dCont && table.dCont[0];
	if(!cont)
		return;
	const target = theWebUI.settings[plugin.targetSetting] || "";
	if((cont.getAttribute(plugin.targetAttr) || "") === target)
		return;
	let style = document.getElementById(plugin.targetStyleId);
	if(target)
	{
		if(!style)
		{
			style = document.createElement("style");
			style.id = plugin.targetStyleId;
			document.head.appendChild(style);
		}
		style.textContent = plugin.targetCSS(target);
		cont.setAttribute(plugin.targetAttr, target);
	}
	else
	{
		if(style)
			style.remove();
		cont.removeAttribute(plugin.targetAttr);
	}
};

// The core only saves a webui.* setting when its element exists, so the key
// has to be in the read-back model before the settings are collected.
for(const key of [plugin.highlightSetting, plugin.targetSetting])
	if($type(theWebUI.settings[key]) != "string")
		theWebUI.settings[key] = "";

if(plugin.canChangeColumns())
{
	plugin.loadMainCSS();

	plugin.applyHighlight = function()
	{
		const table = theWebUI.getTable("trt");
		if(table && theWebUI.torrents)
			for(const hash in theWebUI.torrents)
				table.setAttr(hash, plugin.torrentRowAttr(theWebUI.torrents[hash]));
	};

	// This is the only dxSTable prototype patch in the tree, and a torrent-list
	// hook would not do: addTorrents hands the rows to the table from a
	// background task (taskAddTorrents) that is still running when addTorrents
	// returns, so an attribute applied after addTorrents would miss the rows
	// handed over later, until the next poll. setRowById is where each row
	// actually reaches the table, so it covers new and already drawn rows alike.
	plugin.setRowById = dxSTable.prototype.setRowById;
	plugin.wrappedSetRowById = function(ids, sId, icon, attr)
	{
		if(this.prefix === "trt") {
			plugin.applyTarget(this);
			const hAttr = plugin.torrentRowAttr(ids);
			if (!attr) {
				attr = hAttr;
			} else {
				let hasOwn = false;
				for (const k in attr) {
					if (Object.prototype.hasOwnProperty.call(attr, k)) { hasOwn = true; break; }
				}
				attr = hasOwn ? Object.assign({}, attr, hAttr) : hAttr;
			}
		}
		return plugin.setRowById.call(this, ids, sId, icon, attr);
	};
	dxSTable.prototype.setRowById = plugin.wrappedSetRowById;

	plugin.config = theWebUI.config;
	theWebUI.config = function()
	{
		this.tables.trt.columns.push({text: 'SeedingTime', width: '100px', id: 'seedingtime', type: TYPE_NUMBER});
		this.tables.trt.columns.push({text: 'AddTime', width: '110px', id: 'addtime', type: TYPE_NUMBER});
		plugin.trtFormat = this.tables.trt.format;
		this.tables.trt.format = function(table,arr)
		{
			for(var i in arr)
			{
			        var s = table.getIdByCol(i);
				if(s=="seedingtime")
					arr[i] = arr[i] != -1 ? theConverter.time(arr[i],true) : "";
				else
				if(s=="addtime")
					arr[i] = arr[i] != -1 ? theConverter.date(arr[i]) : "";
		        }
			return(plugin.trtFormat(table,arr));
		}
		plugin.config.call(this);
		plugin.reqId1 = theRequestManager.addRequest("trt", theRequestManager.map("d.get_custom=")+"seedingtime",function(hash,torrent,value)
		{
			const epochSeconds = iv(value);
			torrent.seedingtime = (epochSeconds > 3600*24*365) ? Math.max(0, new Date().getTime()/1000-(epochSeconds+theWebUI.deltaTime/1000)) : -1;
		});
		plugin.reqId2 = theRequestManager.addRequest("trt", theRequestManager.map("d.get_custom=")+"addtime",function(hash,torrent,value)
		{
			const epochSeconds = iv(value);
			torrent.addtime = (epochSeconds > 3600*24*365) ? epochSeconds : -1;
		});
		plugin.trtRenameColumn();
	}

	plugin.trtRenameColumn = function()
	{
		if(plugin.allStuffLoaded)
		{
			theWebUI.getTable("trt").renameColumnById("seedingtime",theUILang.seedingTime);
			theWebUI.getTable("trt").renameColumnById("addtime",theUILang.addTime);
			if(thePlugins.isInstalled("rss"))
				plugin.rssRenameColumn();
			if(thePlugins.isInstalled("extsearch"))
				plugin.tegRenameColumn();
		}
		else
			setTimeout(arguments.callee,1000);
	}

	plugin.rssRenameColumn = function()
	{
		if(theWebUI.getTable("rss").created)
		{
			theWebUI.getTable("rss").renameColumnById("seedingtime",theUILang.seedingTime);
			theWebUI.getTable("rss").renameColumnById("addtime",theUILang.addTime);
		}
		else
			setTimeout(arguments.callee,1000);
	}

	plugin.tegRenameColumn = function()
	{
		if(theWebUI.getTable("teg").created)
		{
			theWebUI.getTable("teg").renameColumnById("seedingtime",theUILang.seedingTime);
			theWebUI.getTable("teg").renameColumnById("addtime",theUILang.addTime);
		}
		else
			setTimeout(arguments.callee,1000);
	}
}

// The field lives on the General settings page next to the other UI options,
// its label and input sharing one cell like the rest of that row. Its id is
// the setting key, so setSettings collects it and loadSettings restores it
// whenever the settings are reloaded, like any other webui.* input.
plugin.addHighlightField = function()
{
	const id = plugin.highlightSetting;
	if(!plugin.enabled || $$(id))
		return;
	const row = $("#st_gl").find(".row").first();
	if(!row.length)
	{
		// The options window is built before the plugins load today. Should
		// that order change, wait for the General page instead of silently
		// leaving the field out.
		setTimeout(plugin.addHighlightField, 1000);
		return;
	}
	row.append(
		$("<div>").addClass("col-md-6").append(
			$("<label>").attr({for: id}).text(theUILang.seedingTimeHighlight + ": "),
			$("<input>").attr({type:"text", id:id, maxlength:12, placeholder:"1d"})
				.addClass("TextboxNormal").val(theWebUI.settings[id]),
		),
		$("<div>").addClass("col-md-6").append(
			$("<label>").attr({for: plugin.targetSetting}).text(theUILang.seedingTimeHighlightTarget + ": "),
			$("<select>").attr({id: plugin.targetSetting}),
		),
	);
	plugin.fillTargetOptions();
	// With rTorrent down, addAndShowSettings shows the dialog without reloading
	// the settings, so a cancelled edit would otherwise linger in the field.
	// addHandler, not setHandler: that would replace the theme plugin's own
	// beforeShow handler for this dialog.
	theDialogManager.addHandler('stg','beforeShow',function()
	{
		$($$(id)).val(theWebUI.settings[id]);
		plugin.fillTargetOptions();
	});
};

// The whole row, then every column of the torrent list in its current order
// and under its current header. Rebuilt whenever the dialog opens, since
// columns are added, moved and renamed after the field is made. A saved
// column the list no longer has stays selectable: an absent option would
// read back as no value and overwrite the choice on OK.
plugin.fillTargetOptions = function()
{
	const select = $($$(plugin.targetSetting));
	const table = theWebUI.getTable("trt");
	const saved = theWebUI.settings[plugin.targetSetting] || "";
	const options = [$("<option>").val("").text(theUILang.seedingTimeHighlightRow)];
	let found = !saved;
	if(table && table.colsdata)
		for(let i = 0; i < table.cols; i++)
		{
			const colId = table.getIdByCol(table.colOrder[i]);
			found = found || (colId === saved);
			options.push($("<option>").val(colId).text(table.colsdata[i].text));
		}
	if(!found)
		options.push($("<option>").val(saved).text(saved));
	select.empty().append(options).val(saved);
};

plugin.onLangLoaded = function()
{
	if(plugin.canChangeOptions() && plugin.canChangeColumns())
	{
		plugin.addHighlightField();
		if(!plugin.setSettings)
		{
			plugin.setSettings = theWebUI.setSettings;
			theWebUI.setSettings = function()
			{
				plugin.setSettings.call(this);
				plugin.applyHighlight();
				plugin.applyTarget();
			};
		}
	}
};

plugin.onRemove = function()
{
	if(plugin.wrappedSetRowById && (dxSTable.prototype.setRowById === plugin.wrappedSetRowById))
		dxSTable.prototype.setRowById = plugin.setRowById;
	$("#" + plugin.targetStyleId).remove();
	$(".stable").removeAttr(plugin.targetAttr);
	theWebUI.getTable("trt").removeColumnById("seedingtime");
	theWebUI.getTable("trt").removeColumnById("addtime");
	if(thePlugins.isInstalled("rss"))
	{
		theWebUI.getTable("rss").removeColumnById("seedingtime");
		theWebUI.getTable("rss").removeColumnById("addtime");
	}
	if(thePlugins.isInstalled("extsearch"))
	{
		theWebUI.getTable("teg").removeColumnById("seedingtime");
		theWebUI.getTable("teg").removeColumnById("addtime");
	}
	theRequestManager.removeRequest( "trt", plugin.reqId1 );
	theRequestManager.removeRequest( "trt", plugin.reqId2 );
}
