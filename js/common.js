/*
 *      Misc objects.
 *
 */

function $$(id)
{
	return((typeof id == 'string') ? document.getElementById(id) : id);
}

function $type(obj)
{
	return( (obj == undefined) ? false : (obj.constructor == Array) ? "array" : typeof obj );
}

var browser = new browserDetect();

// Two questions the UI asks separately.
//
// touchable: can this device deliver touch events? A laptop with a touchscreen
// answers yes, and still has a mouse and a keyboard.
//
// touchPrimary: is touch the way this device is pointed at? That is what to ask
// wherever the alternative is a hovering cursor or a physical keyboard, and the
// touchscreen laptop answers no.
$.extend($.support,
{
	touchable: ("ontouchstart" in window) || (navigator.maxTouchPoints > 0),
	touchPrimary: window.matchMedia("(hover: none) and (pointer: coarse)").matches
});

(function()
{
	var measured = false;
	var sbWidth = 0;
	var sbHeight = 0;
	function measureScrollbars()
	{
		if (measured || !document.body) return;
		measured = true;
		var i = document.createElement('p');
		i.style.width = '100%';
		i.style.height = '200px';
		var o = document.createElement('div');
		o.style.position = 'absolute';
		o.style.top = '0px';
		o.style.left = '0px';
		o.style.visibility = 'hidden';
		o.style.width = '200px';
		o.style.height = '150px';
		o.style.overflow = 'hidden';
		o.appendChild(i);
		document.body.appendChild(o);
		var w1 = i.offsetWidth;
		var h1 = i.offsetHeight;
		o.style.overflow = 'scroll';
		var w2 = i.offsetWidth;
		var h2 = i.offsetHeight;
		if (w1 == w2) w2 = o.clientWidth;
		if (h1 == h2) h2 = o.clientWidth;
		document.body.removeChild(o);
		sbWidth = w1 - w2;
		sbHeight = h1 - h2;
	}
	Object.defineProperties(window, {
		scrollbarWidth: {
			configurable: true,
			get: function() { measureScrollbars(); return sbWidth; },
			set: function(v) { measured = true; sbWidth = v; }
		},
		scrollbarHeight: {
			configurable: true,
			get: function() { measureScrollbars(); return sbHeight; },
			set: function(v) { measured = true; sbHeight = v; }
		}
	});
})();

if(browser.isKonqueror)
{
	$.fn.inheritedval = $.fn.val;
	$.fn.val = function( value )
	{
		if( this.length && $.nodeName( this[0], "textarea" ) && (value !== undefined))
		{
			var tarea = this[0];
			if(tarea.lastChild)
				tarea.removeChild(tarea.lastChild);
			tarea.appendChild(document.createTextNode(value));
			return(this);
		}
		else
			return($.fn.inheritedval.call(this,value));
	};
	$.fn.show = function(speed,callback)
	{
		return(this.each(function()
		{
			this.style.display = "block";
		}));
	};
	$.fn.hide = function(speed,callback)
	{
		return(this.each(function()
		{
			this.style.display = "none";
		}).end());
	};
}

$.event.inheritedfix = $.event.fix;
$.event.fix = function(e)
{
	e = $.event.inheritedfix(e);
	e.fromTextCtrl = (e.target && e.target.tagName && (/^input|textarea|a$/i).test(e.target.tagName));
	e.maybeSecondaryClick = browser.maybeSecondaryClick(e);
	if(!e.metaKey)
		e.metaKey = e.ctrlKey;
	return(e);
}
$.fn.extend(
{
	mouseclick: function( handler )
	{
		var contextMenuPresent = ("oncontextmenu" in document.createElement("foo"));
	        return( this.each( function()
	        {
	        	if($type(handler)=="function")
	        	{
				if(contextMenuPresent)
				{
					// A mousedown that may be a secondary click is not acted on
					// until the gesture says which click it was.
					var held = null;
					$(this).on( "contextmenu", function(e)
					{
						held = null;
						e.which = 3;
						e.button = 2;
						e.metaKey = false;	// for safari
						e.shiftKey = false;	// for safari
                                                return(handler.apply(this,arguments));
					});
                                        $(this).on('mousedown', function(e)
					{
						held = null;
						if(e.which == 3)
							return;
						if(!e.maybeSecondaryClick)
							return(handler.apply(this,arguments));
						held = { self: this, args: arguments };
					});
					$(this).on('mouseup', function(e)
					{
						var call = held;
						held = null;
						if(call && e.maybeSecondaryClick)
							return(handler.apply(call.self,call.args));
					});
				}
				else
				if(browser.isOpera)
				{
			        	$(this).on('mousedown', function(e)
					{
						if(e.which==3)
						{
							if(e.target)
							{
								var c = $(this).data("btn");
								if(c)
									c.remove();
								c = $("<input type=button>").css(
								{
									"z-index": 10000, position: "absolute",
									top: (e.clientY - 2), left: (e.clientX - 2),
									width: 5, height: 5,
									opacity: 0.01
								});
								$(document.body).append(c);
								$(this).data("btn",c);
							}
						}
						return(handler.apply(this,arguments));
					});
					$(this).on('mouseup', function(e)
					{
						var c = $(this).data("btn");
						if(c)
						{
							c.remove();
							$(this).data("btn",null);
							if((e.which==3) &&! (/^input|textarea|a$/i).test(e.target.tagName))
								return(false);
						}
					});
				}
				else
					$(this).on('mousedown', handler );
			}
			else
			{
				if(contextMenuPresent)
				{
					$(this).off( "contextmenu" );
					$(this).off( "mouseup" );
				}
				else
				if(browser.isOpera)
					$(this).off( "mouseup" );
				$(this).off( "mousedown" );
			}
		}));
	},

	enableSysMenu: function() {
		return this
			.on("contextmenu", (e) => e.stopImmediatePropagation())
			.on("selectstart", (e) => {e.stopImmediatePropagation(); return true;});
	},

	setCursorPosition: function(pos)
	{
		if($(this).get(0).setSelectionRange)
		{
			$(this).get(0).setSelectionRange(pos, pos);
		}
		else
			if($(this).get(0).createTextRange)
			{
				var range = $(this).get(0).createTextRange();
				range.collapse(true);
				range.moveEnd('character', pos);
				range.moveStart('character', pos);
				range.select();
			}
		return(this);
	}
});

function addslashes(str)
{
	// eslint-disable-next-line no-control-regex -- intentional: escape NUL, LF and CR
	return( (str + '').replace(/[\\"']/g, '\\$&').replace(/\u0000/g, '\\0').replace(/\u000A/g, '\\n').replace(/\u000D/g, '\\r') );
}

/**
 * A ruTorrent wrapper to parse an input value as an integer.
 * @param {any} val Input value to be parsed as an integer.
 * @returns {number} The parsed result as an integer.
 */
function iv(val) {
	if (!val) return 0;
	if (typeof val === "number") {
		if (val !== val || !isFinite(val)) return 0;
		return (val > -1e21 && val < 1e21) ? Math.trunc(val) : parseInt(val + "");
	}
	const v = parseInt(typeof val === "string" ? val : val + "");
	return v === v ? v : 0;
}

/**
 * A ruTorrent wrapper to parse an input value as n float.
 * @param {any} val Input value to be parsed as a float.
 * @returns {number} The parsed result as a float.
 */
function ir(val) {
	if (!val) return 0;
	if (typeof val === "number") return val === val ? val : 0;
	const v = parseFloat(typeof val === "string" ? val : val + "");
	return v === v ? v : 0;
}

/**
 * Link the enabled status of a series of HTML elements
 * with a checkbox or a dropdown select.
 * @param {HTMLInputElement | HTMLSelectElement} obj The HTML element
 * to be linked to.
 * @param {boolean | string} _33 An additional option when linking.
 *
 * (1) When linking to a checkbox, a falsey value will enable the linked
 * objects when the checkbox is checked on.
 *
 * (2) When linking to a dropdown select, it should be one of the values
 * from the options, which will disable the linked elements when selected.
 * @param {string[]} lst An array of HTML `id`s of elements to be linked.
 */
function linked(obj, _33, lst) {
	const tn = obj.tagName.toLowerCase();
	if ((tn === "input") && (obj.type === "checkbox"))
		var d = _33 ? obj.checked : !obj.checked;
	else if (tn === "select") {
		var v = obj.options[obj.selectedIndex].value;
		d = (v === _33) ? true : false;
	} else {
		return;
	}
	lst.forEach(id => {
		// Disabled for good when rTorrent ignores the setting, see correctContent().
		if ($(`#${id}`).is("[data-ignored-by-rtorrent]"))
			return;
		$(`#${id}`).prop({disabled:d});
		d ? $(`#lbl_${id}`).addClass("disabled") : $(`#lbl_${id}`).removeClass("disabled");
	});
}

function escapeHTML(str)
{
	if (str === null || str === undefined) return '';
	return String(str)
		.split('&').join('&amp;')
		.split('<').join('&lt;')
		.split('>').join('&gt;')
		.split('"').join('&quot;')
		.split("'").join('&#039;');
}

/**
 * Converts HTTP and HTTPS URLs in tracker status messages to safe, clickable HTML links.
 * Excludes trailing punctuation, brackets, quotes, and backslashes from the link.
 *
 * @param {string} text Raw tracker status message
 * @returns {string} Safe HTML string with clickable links
 */
function getClickableTrackerStatus(text)
{
	if (!text) return '';
	var sanitized = escapeHTML(text);
	var linked = sanitized.replace(/https?:\/\/[^\s<>"']+/gi, function(match) {
		var entityMatch = match.match(/&(?:quot|#039|#39|lt|gt);/i);
		var truncated = entityMatch ? match.substring(0, entityMatch.index) : match;
		var cleanUrl = truncated.replace(/[.,)!?:;\\\]}]+$/g, '');
		var trailing = match.substring(cleanUrl.length);
		return '<a href="' + cleanUrl + '" target="_blank" rel="noopener noreferrer">' + cleanUrl + '</a>' + trailing;
	});
	// A tracker hostname can resolve to both an A and an AAAA record, and
	// libtorrent announces to one address family at a time. When the first
	// family fails it stashes the reason, retries the same tracker over the
	// other family, and if that fails too it reports both joined with ' /// '
	// (TrackerHttp::receive_failed, src/tracker/tracker_http.cc) -- e.g.
	// "Tracker: [Could not connect to server /// Could not resolve hostname]"
	// is IPv4 and IPv6 answering differently about one tracker, not two
	// trackers. There are only two families, so there are only ever two parts.
	// Run together they read as a single garbled sentence, so each answer gets
	// its own line. Done AFTER the linkification: a URL cannot contain a
	// space, so this separator can never fall inside one of the links just
	// built.
	return linked.replace(/ \/\/\/ /g, '<br>');
}


/**
 * Confirm again before taking action.
 * @param {string} title Title of the dialog.
 * @param {string} content Hint of the action to be confirmed.
 * @param {Function} funcYesName Function to be executed if confirmed. Anything
 * else is not run, and the question is not asked.
 */
function askYesNo(title, content, funcYesName) {
	if ($type(funcYesName) !== "function") {
		console.warn("Confirmation action must be a function, not a string: " + funcYesName);
		return;
	}
	if (theDialogManager.ensure)
		theDialogManager.ensure("yesnoDlg");
	$("#yesnoDlg-header").text(title);
	$("#yesnoDlg-content").text(content);
	$("#yesnoOK").off('click').on('click', () => {
		funcYesName();
		theDialogManager.hide("yesnoDlg");
		return false;
	});
	theDialogManager.show("yesnoDlg");
}

function cloneObject( srcObj )
{
	if( srcObj == null ) return(srcObj);
	var newObject;
	switch( typeof(srcObj) )
	{
		case "object":
		{
			newObject = new srcObj.constructor();
			for( var property in srcObj )
				if( Object.prototype.hasOwnProperty.call(srcObj, property) || typeof( srcObj[property] ) === 'object' )
					newObject[property]= cloneObject( srcObj[property] );
			break;
       		}
		default:
		{
			newObject = srcObj;
			break;
		}
	}
	return newObject;
}

function propsCount(obj)
{
	var count = "__count__";
	var hasOwnProp = Object.prototype.hasOwnProperty;
	if(typeof obj[count] === "number" && !hasOwnProp.call(obj, count))
		return obj[count];
	count = 0;
	for (var prop in obj)
		if(hasOwnProp.call(obj, prop))
			++count;
	return(count);
}

var theURLs =
{
	XMLRPCMountPoint 	: "/RPC2",
	AddTorrentURL 		: "php/addtorrent.php",
	SetSettingsURL		: "php/setsettings.php",
	GetSettingsURL		: "php/getsettings.php",
	GetPluginsURL		: "php/getplugins.php",
	GetDonePluginsURL	: "php/doneplugins.php",
	IPQUERYURL		: "https://ipinfo.io/"
};

var _pow10 = [1, 10, 100, 1000, 10000, 100000, 1000000];
var _byteUnits = ['bytes', 'KB', 'MB', 'GB', 'TB', 'PB'];
var _byteUnitsLower = ['bytes', 'kb', 'mb', 'gb', 'tb', 'pb'];
var _convDate = new Date();

var theConverter =
{
	round: function(num, p)
	{
		var mul = (p >= 0 && p < _pow10.length) ? _pow10[p] : Math.pow(10, p);
		var v = Math.floor(num * mul) / mul;
		if (p > 0 && p <= 20 && isFinite(v))
			return v.toFixed(p);
		var s = v + "";
		var d = s.indexOf(".");
		var n = 0;
		if(d >- 1)
		{
			var ind = s.length - d;
			p++;
			if(ind < p)
				n = p - ind;
		}
		else
		{
			if(p > 0)
			{
				n = p;
				s = s + ".";
			}
		}
		for(var i = 0; i < n; i++)
			s += "0";
		return(s);
	},
	time: function(tm,noRound)
	{
		if((noRound==null) && (tm >= 2419200))
			return "\u221e";
//		var val = tm % (604800 * 52);
		var val = Math.max(0, tm);
		var w = iv(val / 604800);
		val = val % 604800;
		var d = iv(val / 86400);
		val = val % 86400;
		var h = iv(val / 3600);
		val = val % 3600;
		var m = iv(val / 60);
		val = iv(val % 60);
		var v = 0;
		var ret = "";
		if(w > 0)
		{
			ret = w + theUILang.time_w;
			v++;
		}
		if(d > 0)
		{
			ret += d + theUILang.time_d;
			v++;
		}
		if((h > 0) && (v < 2))
		{
			ret += h + theUILang.time_h;
	      		v++;
		}
		if((m > 0) && (v < 2))
		{
			ret += m + theUILang.time_m;
			v++;
		}
		if(v < 2)
			ret += val + theUILang.time_s;
		return( ret.substring(0,ret.length-1) );
	},
	bytes: function(bt, context='other')
	{
		var ndx = 0;
		if(bt == 0)
			ndx = 1;
		else
		{
			if(bt < 1024)
			{
				bt /= 1024;
				ndx = 1;
			}
			else
			{
				while(bt >= 1024)
				{
					bt /= 1024;
					ndx++;
				}
			}
		}
		return(this.round(bt, theWebUI.sizeDecimalPlaces(context, _byteUnitsLower[ndx])) + " " + theUILang[_byteUnits[ndx]]);
	},
	speed: function(bt)
	{
		return((bt>0) ? this.bytes(bt)+ "/" + theUILang.s : "");
	},
	date: function(dt,timeOnly)
	{
	        if(dt>3600*24*365)
	        {
			_convDate.setTime(dt*1000);
			var month = _convDate.getMonth()+1;
			month = (month < 10) ? ("0" + month) : month;
			var day = _convDate.getDate();
			day = (day < 10) ? ("0" + day) : day;
			var h = _convDate.getHours();
			var m = _convDate.getMinutes();
			var s = _convDate.getSeconds();
			var am = "";

			if(iv(theWebUI.settings["webui.timeformat"]))
			{
				if(h>12)
				{
					h = h-12;
					am = " PM";
				}
				else
					am = " AM";
			}
			h = (h < 10) ? ("0" + h) : h;
			m = (m < 10) ? ("0" + m) : m;
			s = (s < 10) ? ("0" + s) : s;
			var tm = h+":"+m+":"+s+am;
			dt = '';
			if(!timeOnly)
			{
				switch(iv(theWebUI.settings["webui.dateformat"]))
				{
					case 1:
					{
						dt = _convDate.getFullYear()+"-"+month+"-"+day+" ";
						break;
					}
					case 2:
					{
						dt = month+"/"+day+"/"+_convDate.getFullYear()+" ";
						break;
					}
					default:
					{
						dt = day+"."+month+"."+_convDate.getFullYear()+" ";
						break;
					}
				}
			}
			return(dt+tm);
		}
		return('');
	}
};

var theNormalizer = {
	encloses: ['[]', '{}', '()'],
	getLabel(s) {
		let res;
		if (s !== null) {
			for (const enclose of this.encloses) {
				const o = enclose.substr(0, 1);
				const c = enclose.substr(1, 1);
				const re = new RegExp(`^\\${o}(.*?)\\${c}`, 'i');
				const matches = re.exec(s);
				if (matches) {
					res = [matches[1], s.substr(matches[0].length)];
					break;
				}
			}
		}
		return res;
	},
	clean(s, sortable = true) {
		if (s !== null && s.length) {
			if (sortable) {
				// replace dot, underscore, and dash with whitespace
				// replace multiple whitespace with single whitespace
				s = s
					.replace(/(\.|_|-)/g, ' ')
					.replace(/\s{2,}/g, ' ');
			} else {
				s = s
					.replace(/^(\.|_|-)/g, ' ')
					.replace(/(\.|_|-)$/g, ' ');
			}
			s = s.trim();
		}
		return s;
	},
	normalize(s, sortable = true) {
		if (s !== null) {
			// get label
			const label = this.getLabel(s);
			if (label) {
				s = label[1];
			}
			s = this.clean(s, sortable);
			if (sortable) {
				// ignore 'the' in the beginning text
				if (s.length && s.toLowerCase().substr(0, 3) === 'the') {
					s = s
						.substr(3)
						.trim();
				}
			}
			// append label if necessary
			if (s.length && label) {
				s += ` \`${label[0]}\``;
			}
			// treat label as string
			if (s.length === 0 && label) {
				s = label[0];
			}
		}
		return s;
	}
}

var theFormatter =
{
	torrents: function(table,arr)
	{
		for(var i = 0, len = arr.length; i < len; i++)
		{
			if(!(i in arr)) continue;
			if(arr[i]==null)
				arr[i] = '';
			else
   			switch(i)
			{
				case 0:
					if (theWebUI.settings["webui.normalize_torrent_name"]) {
						arr[i] = theNormalizer.normalize(arr[i], false);
					}
					break;
				case 3:
					arr[i] = (arr[i] / 10) + "%";
					break;
				case 2:
				case 4:
				case 5:
				case 15:
					arr[i] = theConverter.bytes(arr[i], 'table');
					break;
				case 6:
					arr[i] = (arr[i] ==- 1) ? "\u221e" : theConverter.round(arr[i] / 1000, 3);
					break;
				case 7:
				case 8:
					arr[i] = theConverter.speed(arr[i]);
					break;
				case 9:
					arr[i] = (arr[i] <=- 1) ? "\u221e" : theConverter.time(arr[i]);
					break;
				case 13:
					arr[i] = theFormatter.tPriority(arr[i]);
					break;
				case 14:
					arr[i] = theConverter.date(iv(arr[i]));
					break;
			}
		}
		return(arr);
	},
	tPriority: function(no)
	{
		var ret = "";
		switch(iv(no))
		{
			case 0:
				ret = theUILang.Dont_download;
				break;
			case 1:
				ret = theUILang.Low_priority;
				break;
			case 2:
				ret = theUILang.Normal_priority;
				break;
			case 3:
				ret = theUILang.High_priority;
				break;
		}
		return(ret);
	},
	fPriority: function(no)
	{
		var ret = "";
		switch(iv(no))
		{
			case -1:
				ret = "?";
				break;
			case 0:
				ret = theUILang.Dont_download;
				break;
			case 1:
				ret = theUILang.Normal_priority;
				break;
			case 2:
				ret = theUILang.High_priority;
				break;
		}
		return(ret);
	},
	yesNo: function(no)
	{
		var ret = "";
		switch(iv(no))
		{
			case 0:
				ret = theUILang.no;
				break;
			case 1:
				ret = theUILang.yes;
				break;
		}
		return(ret);
	},
	trackerType: function(no)
	{
		var ret = "";
		switch(iv(no))
		{
			case 1:
				ret = "http";
				break;
			case 2:
				ret = "udp";
				break;
			case 3:
				ret = "dht";
				break;
		}
		return(ret);
	},
	pluginStatus: function(no)
	{
		var ret = "";
		switch(iv(no))
		{
			case 0:
				ret = theUILang.plgDisabled;
				break;
			case 1:
				ret = theUILang.plgLoaded;
				break;
		}
		return(ret);
	},
	pluginLaunch: function(no)
	{
		var ret = "";
		switch(iv(no))
		{
			case 0:
				ret = theUILang.Disabled;
				break;
			case 1:
				ret = theUILang.Enabled;
				break;
			case 2:
				ret = theUILang.plgLocked;
				break;
		}
		return(ret);
	},
	peers: function(table,arr)
	{
		for(var i in arr)
		{
			if(arr[i]==null)
				arr[i] = '';
			else
   			switch(table.getIdByCol(i))
   			{
      				case 'done' :
      					arr[i] = arr[i]+"%";
	      				break;
				case 'downloaded' :
				case 'uploaded' :
        			case 'peerdownloaded' :
      					arr[i] = theConverter.bytes(arr[i]);
      					break;
	      			case 'dl' :
      				case 'ul' :
        			case 'peerdl' :
					arr[i] = theConverter.speed(arr[i]);
      					break;
	      		}
	   	}
		return(arr);
	},
	trackers: function(table,arr)
	{
		for(var i in arr)
		{
			if(arr[i]==null)
				arr[i] = '';
			else
		        switch(table.getIdByCol(i))
   			{
      				case 'type' :
      					arr[i] = theFormatter.trackerType(arr[i]);
	      				break;
      				case 'enabled' :
      				case 'private' :
      					arr[i] = theFormatter.yesNo(arr[i]);
      					break;
      				case 'interval' :
	      				arr[i] = theConverter.time(arr[i]);
      					break;
      				case 'last' :
					arr[i] = arr[i] > 0 ? theConverter.time(arr[i], true) : '';
      					break;
	      		}
		}
		return(arr);
	},
	plugins: function(table,arr)
	{
		for(var i in arr)
		{
			if(arr[i]==null)
				arr[i] = '';
			else
		        switch(table.getIdByCol(i))
   			{
      				case 'status' :
      					arr[i] = theFormatter.pluginStatus(arr[i]);
	      				break;
      				case 'launch' :
      					arr[i] = theFormatter.pluginLaunch(arr[i]);
	      				break;
      				case 'version' :
      					arr[i] = new Number(arr[i]).toFixed(2);
	      				break;
	      		}
		}
		return(arr);
	},
	files: function(table,arr)
	{
		for(var i in arr)
		{
			if(arr[i]==null)
				arr[i] = '';
			else
   			switch(table.getIdByCol(i))
   			{
      				case 'size' :
      				case 'done' :
      					arr[i] = theConverter.bytes(arr[i], 'table');
      					break;
	      			case 'percent' :
      					arr[i] = arr[i] + "%";
      					break;
	      			case 'priority' :
      					arr[i] = theFormatter.fPriority(arr[i]);
      					break;
	      		}
	   	}
		return(arr);
	},
};

var theSearchEngines =
{
	sites:
	[
		{ name: 'The Pirate Bay', 	url: 'http://thepiratebay.org/search.php?q=' },
		{ name: '', 			url: '' },
		{ name: 'Google', 		url: 'http://google.com/search?q=' }
	],
	current: 0,

	run: function()
	{
		const q = $("#query").val();
		if(theSearchEngines.current >= 0)
			openInNewTab(theSearchEngines.sites[theSearchEngines.current].url + encodeURIComponent(q));
		else
			theWebUI.setTeg(q);
	},
	set: function( no, noSave )
	{
		theSearchEngines.current = no;
		if (no !== -1)
		{
			theWebUI.categoryList.setQuickSearch(null);
		}
		if(!noSave)
			theWebUI.save();
	},
	show: function()
	{
		theContextMenu.clear();
		$.each(this.sites,function(ndx,val)
		{
			if(val.name=="")
				theContextMenu.add([CMENU_SEP]);
			else
			if(theSearchEngines.current==ndx)
				theContextMenu.add([CMENU_SEL, val.name, () => theSearchEngines.set(ndx)]);
			else
				theContextMenu.add([val.name, () => theSearchEngines.set(ndx)]);
		});
		theContextMenu.add([CMENU_SEP]);
		if(theSearchEngines.current==-1)
			theContextMenu.add([CMENU_SEL, theUILang.innerSearch, () => theSearchEngines.set(-1)]);
		else
			theContextMenu.add([theUILang.innerSearch, () => theSearchEngines.set(-1)]);
		var offs = $("#search").offset();
		theContextMenu.show(offs.left-5,offs.top+5+$("#search").height());
        }
};

var Timer = function()
{
	this.initial = 0;
	this.interval = 0;
};

Timer.prototype.start = function()
{
	this.initial = (new Date()).getTime();
};

Timer.prototype.stop = function()
{
	this.interval = (new Date()).getTime() - this.initial;
};

var theTabs = {
	tabs: {
		gcont: theUILang.General,
		FileList: theUILang.Files,
		TrackerList: theUILang.Trackers,
		PeerList: theUILang.Peers,
		Speed: theUILang.Speed,
		PluginList: theUILang.Plugins,
		lcont: theUILang.Logger
  },

	init: function() {
		$("#tabbar").append(
			...Object.entries(this.tabs).map(([id, name]) => $("<li>").attr({id:`tab_${id}`}).addClass("nav-item").append(
				$("<a>").attr({href:"#"}).on(
					"click", () => theTabs.show(id)
				).on("click", (ev) => ev.target.blur()).addClass("nav-link").text(name),
			)),
		);
		this.show("gcont");
		$('#gcont,#lcont').enableSysMenu();
	},
	onShow : function(id)
	{
	},
   	show : function(id)
	{
   		var p = null, l = null;
   		for(var n in this.tabs)
   		{
      			if((l = $("#tab_" + n)).length && (p = $('#'+n)).length)
      			{
         			if(n == id)
         			{
            				p.show();
            				var prefix = null;
            				switch(n)
            				{
            					case "FileList":
							if(theWebUI.dID!="")
								theWebUI.updateFiles(theWebUI.dID);
							prefix = "fls";
							break;
               					case "TrackerList":
							prefix = "trk";
							break;
               					case "PeerList":
               						theWebUI.setActiveView(id);
							theWebUI.updatePeers();
							prefix = "prs";
							break;
						case "PluginList":
							prefix = "plg";
							break;
               					case "Speed":
               						theWebUI.setActiveView(id);
               						theWebUI.speedGraph.resize();
               						break;
						default:
							this.onShow(n);
               				}
               				if(prefix)
               				        theWebUI.getTable(prefix).refreshRows();
               				theWebUI.setActiveView(id);
            				l.addClass("selected").css("z-index",1);
            			}
         			else
         			{
            				p.hide();
            				l.removeClass("selected").css("z-index",0);
            			}
         		}
      		}
   	}
};

function repeatedErrorSuffix(repetitions) {
	return repetitions > 1 ? " ×" + repetitions : "";
}

function log(text,noTime,divClass,force,collapse) {
	const tm = noTime ? "" : `[${theConverter.date(new Date().getTime() / 1000)}]`;
	if(!divClass)
		divClass = 'std';
	const obj = $("#lcont");
	if (obj.length) {
		let entry = $(obj[0].lastElementChild);
		const previous = collapse && entry.data("repeatedError");
		let repetitions = 1;
		if(previous && previous.text === text) {
			repetitions = ++previous.repetitions;
		} else {
			entry = $("<span>").addClass(divClass).appendTo(obj);
			if(collapse)
				entry.data("repeatedError", {text: text, repetitions: 1});
		}
		entry.text(tm + " " + text + repeatedErrorSuffix(repetitions));
		obj[0].scrollTop = obj[0].scrollHeight;
		if(iv(theWebUI.settings["webui.log_autoswitch"]) || force)
			theTabs.show("lcont");
	}
}

function noty(msg, status, noTime) {
	const repeatable = status === "error";
	if ($.noty) {
		let existing = $();
		if(repeatable)
			existing = $(".noty_bar").filter(function() {
				const item = $(this).data("repeatedError");
				return item && item.text === msg;
			});
		if(existing.length) {
			const item = existing.data("repeatedError");
			item.repetitions++;
			existing.find(".noty_text").html(escapeHTML(msg) + repeatedErrorSuffix(item.repetitions));
		} else {
			$.noty({
				text: escapeHTML(msg),
				layout : 'bottomRight',
				type: status
			});
			if(repeatable) {
				$(".noty_bar.noty_layout_bottomRight").first()
					.data("repeatedError", {text: msg, repetitions: 1})
					.one("noty.close", function() { $(this).removeData("repeatedError"); });
			}
		}
	}
	const force = iv(theWebUI.settings["webui.log_autoswitch"]) && !$.noty;
	log(msg, noTime, "std", force, repeatable);
}

// The address to give fetch() for url, resolved against the page and with
// no user name or password in it. A page opened as http://user:pass@host/
// carries those credentials in its own address, so a relative url resolves
// to an address that carries them too, and fetch() refuses any such address
// with a TypeError before sending anything. The browser still sends the
// credentials it was given for the page, as it does for every other request
// to the same origin. An address that cannot be parsed is returned as it
// is, for fetch() to report. Append an optional query without re-encoding
// parameters already in the address.
function fetchURL(url, query) {
	try {
		const address = new URL(url, document.baseURI);
		address.username = "";
		address.password = "";
		if(query)
			address.search += (address.search && !address.search.endsWith("&") ? "&" : "") + query;
		return(address.href);
	} catch(e) {
		return(url);
	}
}

// The add-torrent forms of the desktop dialog and of the mobile plugin are
// sent with uploadTorrentForm(). The form's own fields go as they are,
// multipart when the form says so and url-encoded otherwise, with
// json_results, so php/addtorrent.php answers with every item's result as
// json rather than with a redirect to a page that would have to be loaded
// into a frame. done() is called once, with what addTorrentResults() makes
// of the answer.
function uploadTorrentForm(form, done) {
	var data = new FormData(form);
	data.append("json_results", "1");
	// Keep both values when PHP discards an oversized POST body.
	var count = form.elements["torrent_file[]"]?.files?.length;
	var query = count ? "json_results=1&torrent_file_count=" + count : "";
	return(fetch(fetchURL(form.action, query), {
		method: "POST",
		body: (form.enctype == "multipart/form-data") ? data : new URLSearchParams(data),
		credentials: "same-origin",
	}).then(function(response) {
		return(response.ok ? response.text() : null);
	}).then(function(text) {
		var answer = null;
		try {
			answer = JSON.parse(text);
		} catch(e) {}
		return(addTorrentResults(answer));
	}, function() {
		return(addTorrentResults(null));
	}).then(done));
}

// One {text, kind} per item of php/addtorrent.php's json_results answer.
// Apart from the count of missing files, this follows the result page:
// the name and " - " when present, then theUILang["addTorrent" + status];
// "success" for an addition, "alert" for a duplicate, "error" for the rest.
// Names stay data. Both noty() and the mobile plugin's showAlert() escape
// them. An answer with no result -- the origin check's 403, the web
// server's 413 or 5xx page, a lost connection, a body that is not the json
// asked for -- becomes one error, so an upload never ends without a message.
function addTorrentResults(answer) {
	var results = [];
	if(answer && Array.isArray(answer.results)) {
		answer.results.forEach(function(item) {
			if(!item || (typeof item.status !== "string"))
				return;
			if(item.status === "Failed" && Number.isInteger(item.missing) && Number.isInteger(item.selected)) {
				results.push({
					text: theUILang.addTorrentMissingFiles.replace("%1", item.missing).replace("%2", item.selected),
					kind: "error",
				});
				return;
			}
			results.push({
				text: String(((typeof item.name === "string") ? item.name + " - " : "") + theUILang["addTorrent" + item.status]),
				kind: (item.status == "Success") ? "success" : ((item.status == "Duplicate") ? "alert" : "error"),
			});
		});
	}
	if(!results.length)
		results.push({text: theUILang.addTorrentFailed, kind: "error"});
	return(results);
}

// A form posted into a frame without json_results is answered with a page of
// noty(text, kind) calls; uploadFrameAnswer() and uploadResults() read such a
// frame. Null means the frame still holds the blank page it was inserted with, which
// loads before the upload finishes. A failed request leaves the browser's own
// error page there, and that page is cross-origin: reading it throws, so the
// answer is empty.
function uploadFrameAnswer(frame) {
	var d = null;
	try {
		d = frame.contentDocument || frame.contentWindow.document;
	} catch(e) {}
	if(d && (d.location.href == "about:blank"))
		return(null);
	return((d && d.body) ? (d.body.textContent || d.body.innerText || "") : "");
}

// php/addtorrent.php answers an upload with a script of noty(text, kind)
// calls, one per item. Run them against a local noty that collects the pairs
// rather than reading the text out with a pattern: a batch writes several
// calls, and the message lookup is spelled either as a dotted key or as
// theUILang["addTorrent"+"<status>"], depending on the server's version. The
// server writes every name and kind as an escaped JSON literal, so they stay
// data; the caller renders them through noty() or the mobile plugin's
// showAlert(), and both escape.
// An answer with no call at all is a refusal or a failure -- the origin
// check's 403, the web server's 413 or 5xx page, a lost connection -- and
// becomes one error, so an upload never ends without a message.
function uploadResults(answer) {
	var results = [];
	var collect = function(text, kind) {
		results.push({text: String(text), kind: String(kind)});
	};
	// Only lines that start a call run: the renderer writes its calls on one
	// line, and text printed around them, such as a PHP notice, is not part
	// of the answer
	String(answer).split("\n").forEach(function(line) {
		line = line.trim();
		if(line.indexOf("noty(") === 0) {
			try {
				(new Function("noty", "theUILang", line))(collect, theUILang);
			} catch(e) {
				console.error("unreadable add-torrent result:", e);
			}
		}
	});
	if(!results.length)
		results.push({text: theUILang.addTorrentFailed, kind: "error"});
	return(results);
}

function fallbackCopyToClipboard(text)
{
	var textarea = document.createElement("textarea");
	textarea.textContent = text;
	textarea.style.position = "fixed";
	document.body.appendChild(textarea);
	textarea.select();
	try {
		var success = document.execCommand("copy");
		if(success)
			noty( theUILang.copyToClipboardSuccess, "success" );
	} catch (err) {
		prompt(theUILang.copyToClipboardFailed, text);
	} finally {
		document.body.removeChild(textarea);
	}
}

function copyToClipboard(text)
{
	if (!navigator.clipboard)
	{
		fallbackCopyToClipboard(text);
		return;
	}
	navigator.clipboard.writeText(text).then(function() {
		noty( theUILang.copyToClipboardSuccess, "success" );
	}, function(err) {
		fallbackCopyToClipboard(text);
	});
}

function rDirectory()
{
	this.dirs = new Array();
	this.dirs[""] = new Array();
	this.current = "";
}

rDirectory.prototype.addFile = function(aData,no)
{
	var name = aData.name;
	var fileAdded = false;
	while(name.length)
	{
		var file = splitName(name);
		if(!this.dirs[file.path])
		{
			this.dirs[file.path] = {};
			var up = splitName(file.path).path;
			this.dirs[file.path]["_d_"+up] = { data: { name: "..", size: null, done: null, percent: null, priority: -2, prioritize: -2 }, icon: "Icon_Dir", link: up };
		}
		if(!fileAdded)
		{
			var sId = "_f_"+no;
			var data = cloneObject( aData );
			data.name = file.name;
		        if(this.dirs[file.path][sId])
				this.dirs[file.path][sId].data = data;
			else
				this.dirs[file.path][sId] = { "data": data, icon: "Icon_File", link: null };
			fileAdded = true;
		}
		else
		{
			sId = "_d_"+name;
			if(!this.dirs[file.path][sId])
				this.dirs[file.path][sId] = { data: { name: file.name, size: 0, done: 0, percent: 0.0, priority: -1, prioritize: -1 }, icon: "Icon_Dir", link: name };
		}
		name = file.path;
	}

	function splitName(name)
	{
		var ret = { "path": "", "name": name };
		var loc = name.lastIndexOf('/');
		if(loc>=0)
		{
			ret.path = name.substr(0,loc);
			ret.name = name.substr(loc+1);
		}
		return(ret);
	}
}

rDirectory.prototype.updateDirs = function(name)
{
	var dir = this.dirs[name];
	var allStat = { size: 0, done: 0, priority: -2, prioritize: -2 };
	var stat;
	for(var i in dir)
	{
		if(dir[i].data.name!="..")
		{
			if(dir[i].link!=null)
			{
				stat = this.updateDirs(dir[i].link)
				dir[i].data.size = stat.size;
				dir[i].data.done = stat.done;
				dir[i].data.percent = ((dir[i].data.size > 0) ? theConverter.round((dir[i].data.done/dir[i].data.size)*100,1): "100.0");
				dir[i].data.priority = stat.priority;
				dir[i].data.prioritize = stat.prioritize;
			}
			else
				stat = dir[i].data;
			allStat.size+=stat.size;
			allStat.done+=stat.done;
			if(allStat.priority==-2)
				allStat.priority = stat.priority;
			else
				if(allStat.priority!=stat.priority)
					allStat.priority = -1;
			if(allStat.prioritize==-2)
				allStat.prioritize = stat.prioritize;
			else
				if(allStat.prioritize!=stat.prioritize)
					allStat.prioritize = -1;
		}
	}
	return(allStat);
}

// A caller can hold an id from a listing that is no longer the current one --
// a selection that survived a directory change, an event on a row still in the
// DOM. Answer for what is there rather than throwing.
rDirectory.prototype.getEntry = function(k)
{
	var entry = this.dirs[this.current][k];
	if(!entry)
		return(null);
	return((entry.data.name=="..") ? null : entry.data);
}

rDirectory.prototype.isDirectory = function(k)
{
	var entry = this.dirs[this.current][k];
	return(entry ? (entry.link!=null) : false);
}

rDirectory.prototype.getFilesIds = function(arr,current,k,prt,property)
{
	var entry = this.dirs[current][k];
	if(entry.data.name!="..")
	{
		if(entry.link!=null)
		{
	        	for(var i in this.dirs[entry.link])
				this.getFilesIds(arr,entry.link,i,prt,property);
		}
		else
			if(!property || (entry.data[property]!=prt))
				arr.push(k.substr(3));
	}
}

rDirectory.prototype.getDirectory = function()
{
	this.updateDirs(this.current);
	return(this.dirs[this.current]);
}

rDirectory.prototype.setDirectory = function(name)
{
	this.current = name;
}

var theBTClientVersion =
{
	azLikeClients4:
	{
		"AR" : "Ares", "AT" : "Artemis", "AV" : "Avicora", "BE" : "BitTorrent SDK",
		"BG" : "BTGetit", "BI" : "BiglyBT", "bk" : "BitKitten (libtorrent)",
		"BM" : "BitMagnet", "BP" : "BitTorrent Pro (Azureus + Spyware)", "BS" : "BTSlave",
		"BW" : "BitWombat", "BX" : "BittorrentX", "DE" : "Deluge", "DP" : "Propogate Data Client",
		"EB" : "EBit", "FC" : "FileCroc", "FL" : "Flud", "FT" : "FoxTorrent/RedSwoosh",
		"GR" : "GetRight", "GS" : "GSTorrent", "GT" : "go.torrent", "HN" : "Hydranode",
		"JS" : "JSTorrent", "KG" : "KGet", "LC" : "LeechCraft", "LH" : "LH-ABC",
		"MO" : "MonoTorrent", "MR" : "Miro", "MT" : "Moonlight", "NX" : "Net Transport",
		"OS" : "OneSwarm", "OT" : "OmegaTorrent", "PD" : "Pando", "QD" : "QQDownload",
		"RS" : "Rufus", "RT" : "Retriever", "RZ" : "RezTorrent", "SD" : "Xunlei",
		"S~" : "Shareaza beta", "SS" : "SwarmScope", "st" : "SharkTorrent", "ST" : "SymTorrent",
		"SZ" : "Shareaza", "TB" : "Torch", "TN" : "Torrent .NET", "TS" : "TorrentStorm",
		"UL" : "uLeecher!", "UW" : "µTorrent Web", "VG" : "Vagaa", "WY" : "Wyzo",
		"XF" : "Xfplay", "XL" : "Xunlei", "XT" : "XanTorrent", "ZO" : "Zona", "ZT" : "Zip Torrent"
	 },
	azLikeClients3:
	{
		"A~" : "Ares", "AG" : "Ares", "ES" : "Electric Sheep", "FW" : "FrostWire", "HL" : "Halite",
		"IL" : "iLivid", "Lr" : "LibreTorrent", "lt" : "libTorrent (Rakshasa)",
		"LT" : "libtorrent (Rasterbar)", "MG" : "MediaGet", "MP" : "MooPolice", "qB" : "qBittorrent",
		"SM" : "SoMud", "TL" : "Tribler", "TT" : "TuoTu"
	},
	azLikeClients2x2:
	{
		"AX" : "BitPump", "BC" : "BitComet", "CD" : "Enhanced CTorrent", "FX" : "Freebox BitTorrent",
		"WD" : "WebTorrent Desktop", "WW" : "WebTorrent"
	},
	azLikeClientsSpec:
	{
		"AZ" : "Azureus", "BB" : "BitBuddy", "BF" : "BitFlu", "BR" : "BitRocket", "BT" : "BitTorrent",
		"cT" : "CuteTorrent", "CT" : "CTorrent", "FD" : "Free Download Manager",
		"JT" : "Torrent Downloader (jTorrent)", "jT" : "Torrent Downloader (jTorrent)",
		"KT" : "KTorrent", "LP" : "Lphant", "LW" : "LimeWire", "PI" : "PicoTorrent", "SK" : "Spark",
		"TR" : "Transmission", "tT" : "tTorrent", "UM" : "µTorrent for Mac", "UT" : "µTorrent",
		"XX" : "Xtorrent"
	},
	shLikeClients:
	{
		"A" : "ABC", "O" : "Osprey ", "Q" : "BTQueue", "R" : "Tribler", "S" : "Shad0w",
		"T" : "BitTornado", "U" : "UPnP NAT Bit Torrent"
	},
	get: function( origStr )
	{

		function shChar( ch )
		{
			var codes = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz.-";
			var loc = codes.indexOf(ch);
			if(loc<0) loc = 0;
			return(String(loc));
		}

		function shChar2( ch )
		{
			var codes = "0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ.-";
			var loc = codes.indexOf(ch);
			if(loc<0) loc = 0;
			return(String(loc));
		}

		function shChar3( ch )
		{
			var codes = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ[\\]^_`abcdefghijklmnopqrstuvwxyz";
			var loc = codes.indexOf(ch);
			if(loc<0) loc = 0;
			return(String(loc));
		}

		function getMnemonicEnd( ch )
		{
			switch( ch )
		    	{
       				case 'b': case 'B': return " (Beta)";
				case 'd': return " (Debug)";
				case 'x': case 'X': case 'Z': return " (Dev)";
			}
			return("");
		}

		var ret = null;
		var str = unescape(origStr);
		if(str.match(/^-[A-Z~][A-Z~][A-Z0-9][A-Z0-9]..-/i))
		{
	        	var sign = str.substr(1,2);
			var cli = this.azLikeClientsSpec[sign];
			if(cli)
			{
			        switch(sign)
			        {
					case 'BF':
					case 'LW':
						ret = cli;
						break;
					case 'BT':
						ret = cli+" "+shChar2(str.charAt(3))+"."+shChar2(str.charAt(4))+"."+shChar2(str.charAt(5))+getMnemonicEnd(str.charAt(6));
						break;
					case 'UT':
					case 'UM':
						ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+"."+shChar(str.charAt(5))+getMnemonicEnd(str.charAt(6));
						break;
					case 'TR':
						if(str.substr(3,2)=='00')
						{
							if(str.charAt(5)=='0')
								ret = cli+" 0."+str.charAt(6);
							else
								ret = cli+" 0."+parseInt(str.substr(5,2),10);
						}
						else
						{
							var type = str.substr(6,1);
							ret = cli+" "+parseInt(str.substr(3,1),10)+"."+parseInt(str.substr(4,2),10)+(((type=='Z') || (type=='X')) ? '+' : '');
						}
						break;
					case 'KT':
						var ch = str.charAt(5);
               			                if( ch == 'D' )
							ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+" Dev "+shChar(str.charAt(6));
				        	else
					        if( ch == 'R' )
						        ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+" RC "+shChar(str.charAt(6));
						else
						ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+"."+shChar(str.charAt(5));
						break;
					case 'AZ':
						if(str.charAt(3) > '3' || ( str.charAt(3) == '3' && str.charAt(4) >= '1' ))
							cli = "Vuze";
						ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+"."+shChar(str.charAt(5))+"."+shChar(str.charAt(6));
						break;
					case 'BB':
						ret = cli+" "+str.charAt(3)+"."+str.charAt(4)+str.charAt(5)+str.charAt(6);
						break;
					case 'BR':
						ret = cli+" "+str.charAt(3)+"."+str.charAt(4)+" ("+str.charAt(5)+str.charAt(6)+")";
						break;
					case 'CT':
						ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+"."+parseInt(str.substr(5,2),10);
						break;
					case 'XX':
						ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+" ("+parseInt(str.substr(5,2),10)+")";
						break;
					case 'LP':
						ret = cli+" "+parseInt(str.substr(3,1),10)+"."+parseInt(str.substr(5,2),10);
						break;
					case 'tT':
						ret = cli+" "+shChar2(str.charAt(3))+"."+shChar2(str.charAt(4))+"."+shChar2(str.charAt(5))+"."+shChar2(str.charAt(6));
						break;
					case 'FD':
						ret = cli+" "+shChar3(str.charAt(3))+"."+shChar3(str.charAt(4))+"."+shChar3(str.charAt(5));
						break;
					case 'cT':
						ret = cli+" "+shChar3(str.charAt(3))+"."+shChar3(str.charAt(4))+"."+shChar3(str.charAt(5))+"."+shChar3(str.charAt(6));
						break;
					case 'PI':
						ret = cli+" "+str.charAt(3)+"."+str.charAt(4)+str.charAt(5)+"."+str.charAt(6);
						break;
					case 'JT':
					case 'jT':
						ret = cli+" "+str.charAt(3)+"."+str.charAt(4);
						break;
					default:
						ch = str.charAt(6);
						ret = cli+" "+str.charAt(3)+"."+parseInt(str.substr(4,2),10);
						if((ch=='Z') || (ch=='X'))
							ret+='+';
						break;
				}
			}
			else
			{
				cli = this.azLikeClients4[sign];
				if(cli)
					ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+"."+shChar(str.charAt(5))+"."+shChar(str.charAt(6));
				else
				{
					cli = this.azLikeClients3[sign];
					if(cli)
						ret = cli+" "+shChar(str.charAt(3))+"."+shChar(str.charAt(4))+"."+shChar(str.charAt(5));
					else
					{
						cli = this.azLikeClients2x2[sign];
						if(cli)
							ret = cli+" "+parseInt(str.substr(3,2),10)+"."+parseInt(str.substr(5,2),10);
					}
				}
			}
		}
		if(!ret)
		{
			if(str.match(/^[MQ]\d-\d[-\d][-\d][-\d]-/))
			{
				ret = (str.charAt(0)=='Q') ? "Queen Bee " : "BitTorrent ";
				if(str.charAt(4) == '-')
					ret += (str.charAt(1)+"."+str.charAt(3)+"."+str.charAt(5));
				else
					ret += (str.charAt(1)+"."+str.charAt(3)+str.charAt(4)+"."+str.charAt(6));
			}
		        else
			if(str.match(/^-BOW/))
			{
				if( str.substr(4,4)=="A0B" )
	    				ret = "Bits on Wheels 1.0.5";
				else
				if( str.substr(4,4)=="A0C" )
		    			ret = "Bits on Wheels 1.0.6";
				else
					ret = "Bits on Wheels "+str.charAt(4)+"."+str.charAt(5)+"."+str.charAt(6);
			}
			else
			if(str.match(/^AZ2500BT/))
				ret = "BitTyrant (Azureus Mod)";
			else
			if(str.match(/^-BT/))
				ret = "BitTorrent "+str.charAt(3)+"."+parseInt(str.substr(4,2),10)+"."+parseInt(str.substr(6,2),10)+getMnemonicEnd(str.charAt(8));
			else
			if(str.match(/^-UT/))
				ret = "µTorrent "+str.charAt(3)+"."+str.charAt(4)+"."+str.charAt(5);
			else
			if(str.match(/^-FG\d\d\d\d/))
				ret = "FlashGet "+parseInt(str.substr(3,2),10)+"."+parseInt(str.substr(5,2),10);
			else
			if(str.match(/^-SP\d\d\d/))
				ret = "BitSpirit "+str.charAt(3)+"."+str.charAt(4)+"."+str.charAt(5);
			else
			if(str.match(/^346-/))
				ret = "TorrenTopia";
			else
			if(str.match(/^-G3/))
				ret = "G3 Torrent";
			else
			if(str.match(/^LIME/))
				ret = "Limewire";
			else
			if(str.match(/^martini/))
				ret = "Martini Man";
			else
			if(str.match(/^Pando/))
				ret = "Pando";
			else
			if(str.match(/^a0[02]---0/))
				ret = "Swarmy";
			else
			if(str.match(/^10-------/))
				ret = "JVtorrent";
			else
			if(str.match(/^eX/))
				ret = "eXeem";
			else
			if(str.match(/^-aria2-/))
				ret = "aria2";
			else
			if(str.match(/^S3-.-.-./))
				ret = "Amazon S3 "+str.charAt(3)+"."+str.charAt(5)+"."+str.charAt(7);
			else
			if(str.match(/^OP/))
				ret = "Opera (build "+str.substr(2,4)+")";
			else
			if(str.match(/^-ML/))
				ret = "MLDonkey "+str.substr(3,5);
			else
			if(str.match(/^AP/))
				ret = "AllPeers "+str.substr(2,4);
			else
			if(str.match(/^-BL\d\d\d\d\d\d/))
				ret = "BitCometLite";
			else
			if(str.match(/^DNA\d\d\d\d\d\d/))
				ret = "BitTorrent DNA "+parseInt(str.substr(3,2),10)+"."+parseInt(str.substr(5,2),10)+"."+parseInt(str.substr(7,2),10);
			else
			if(str.match(/^Plus/))
				ret = "Plus! v2 "+str.charAt(4)+"."+str.charAt(5)+str.charAt(6);
			else
			if(str.match(/^XBT\d\d\d/))
				ret = "XBT Client "+str.charAt(3)+"."+str.charAt(4)+"."+str.charAt(5)+getMnemonicEnd(str.charAt(6));
			else
			if(str.match(/^Mbrst/))
				ret = "burst! "+str.charAt(5)+"."+str.charAt(7)+"."+str.charAt(9);
			else
			if(str.match(/^btpd/))
				ret = "BT Protocol Daemon "+str.charAt(5)+str.charAt(6)+str.charAt(7);
			else
			if(str.match(/^BLZ/))
				ret = "Blizzard Downloader "+(str.charCodeAt(3)+1)+"."+str.charCodeAt(4);
			else
			if(str.match(/.*UDP0$/))
				ret = "BitSpirit";
			else
			if(str.match(/^QVOD/))
				ret = "QVOD "+str.charAt(4)+"."+str.charAt(5)+"."+str.charAt(6)+"."+str.charAt(7);
			else
			if(str.match(/^-NE/))
				ret = "BT Next Evolution "+str.charAt(3)+"."+str.charAt(4)+"."+str.charAt(5)+"."+str.charAt(6);
			else
			if(str.match(/^-WT-/))
				ret = "BitLet "+str.charAt(4)+"."+str.charAt(5)+"."+str.charAt(6)+"."+str.charAt(7);
			else
			if(str.match(/^-?TI?X/))
				ret = "Tixati "+str.charAt(4)+"."+str.charAt(5)+str.charAt(6);
			else
			{
				var mod = null;
				if(str.match(/^exbc/))
					mod = '';
				else
				if(str.match(/^FUTB/))
					mod = '(Solidox Mod) ';
				else
				if(str.match(/^xUTB/))
					mod = '(Mod 2) ';
				if(mod!=null)
				{
					var isBitlord = (str.substr(6,4)=="LORD");
					var name = isBitlord ? "BitLord " : "BitComet ";
					var major = str.charCodeAt(4);
					var minor = str.charCodeAt(5);
					var sep = ".";
					if(!(isBitlord && major>0) && (minor<10))
						sep+="0";
					ret = name+mod+major+sep+minor;
				}
			}
		}
		if(!ret)
		{
			if(str.match(/^[A-Z]([A-Z0-9\-.]{1,5})/i))
			{
				cli = this.shLikeClients[str.charAt(0)];
				if(cli)
					ret = cli+" "+shChar(str.charAt(1))+"."+shChar(str.charAt(2))+"."+shChar(str.charAt(3));
			}
		}
		return(ret ? ret : "Unknown ("+origStr+")");
	}
};

var _cssRuleCache = null;
var _cssRuleSheetCount = -1;

function getCSSRule( selectorText )
{
	const sheetCount = document.styleSheets.length;
	if (sheetCount !== _cssRuleSheetCount) {
		_cssRuleCache = Object.create(null);
		_cssRuleSheetCount = sheetCount;
	}
	var selectorText1 = selectorText.toLowerCase();
	if (selectorText1 in _cssRuleCache)
		return _cssRuleCache[selectorText1];

	function getRulesArray(i)
	{
		var crossrule = null;
		try {
		if(document.styleSheets[i].cssRules)
			crossrule=document.styleSheets[i].cssRules;
		else
			if(document.styleSheets[i].rules)
				crossrule=document.styleSheets[i].rules;
		} catch(e) {}
		return(crossrule);
	}

	var selectorText2 = selectorText1.replace('.','\\.');
	for( var j=sheetCount-1; j>=0; j-- )
	{
		var rules = getRulesArray(j);
		for( var i=0; rules && i<rules.length; i++ )
		{
			if(rules[i].selectorText)
			{
				var lo = rules[i].selectorText.toLowerCase();
				if((lo==selectorText1) || (lo==selectorText2)) {
					_cssRuleCache[selectorText1] = rules[i];
					return(rules[i]);
				}
			}
		}
	}
	_cssRuleCache[selectorText1] = null;
	return(null);
}

function RGBackground( selector )
{
        this.channels = [0,0,0];
        if(selector)
        {
		var cs;
                var rule = getCSSRule(selector);
		if(rule)
			cs = rule.style.backgroundColor;
		else
			cs = selector;
		if(cs.charAt(0) == '#')
       			cs = cs.substr(1);
		cs = cs.replace(/ /g,'').toLowerCase();
		var colorDefs =
		[
       			{
				re: /^rgb\((\d{1,3}),\s*(\d{1,3}),\s*(\d{1,3})\)$/,
       				process: function(bits)
	        		{
					return([iv(bits[1]),iv(bits[2]),iv(bits[3])]);
				}
			},
			{
				re: /^(\w{2})(\w{2})(\w{2})$/,
				process: function(bits)
				{
		        	        return([parseInt(bits[1], 16),parseInt(bits[2], 16),parseInt(bits[3], 16)]);
				}
			},
			{
				re: /^(\w{1})(\w{1})(\w{1})$/,
				process: function (bits)
				{
					return([parseInt(bits[1] + bits[1], 16),parseInt(bits[2] + bits[2], 16),parseInt(bits[3] + bits[3], 16)]);
				}
			}
		];
		for(var i = 0; i < colorDefs.length; i++)
		{
			var bits = colorDefs[i].re.exec(cs);
			if(bits)
			{
				this.channels = colorDefs[i].process(bits);
				break;
			}
		}
	}
	return(this);
}

RGBackground.prototype.getColor = function()
{
	var r = this.channels[0].toString(16);
        var g = this.channels[1].toString(16);
        var b = this.channels[2].toString(16);
        if(r.length == 1) r = '0' + r;
        if(g.length == 1) g = '0' + g;
        if(b.length == 1) b = '0' + b;
        return('#' + r + g + b);
}

RGBackground.prototype.setGradient = function(beginColor,endColor,percent)
{
	this.channels[0] = beginColor.channels[0] + iv(percent * (endColor.channels[0] - beginColor.channels[0]) / 100);
	this.channels[1] = beginColor.channels[1] + iv(percent * (endColor.channels[1] - beginColor.channels[1]) / 100);
	this.channels[2] = beginColor.channels[2] + iv(percent * (endColor.channels[2] - beginColor.channels[2]) / 100);
	return(this);
}

function getCRC( str, crc )
{
	var crc16Tab = new Array(
		0x0000,0x1021,0x2042,0x3063,0x4084,0x50A5,0x60C6,0x70E7,0x8108,0x9129,0xA14A,0xB16B,0xC18C,
		0xD1AD,0xE1CE,0xF1EF,0x1231,0x0210,0x3273,0x2252,0x52B5,0x4294,0x72F7,0x62D6,0x9339,0x8318,
		0xB37B,0xA35A,0xD3BD,0xC39C,0xF3FF,0xE3DE,0x2462,0x3443,0x0420,0x1401,0x64E6,0x74C7,0x44A4,
		0x5485,0xA56A,0xB54B,0x8528,0x9509,0xE5EE,0xF5CF,0xC5AC,0xD58D,0x3653,0x2672,0x1611,0x0630,
		0x76D7,0x66F6,0x5695,0x46B4,0xB75B,0xA77A,0x9719,0x8738,0xF7DF,0xE7FE,0xD79D,0xC7BC,0x48C4,
		0x58E5,0x6886,0x78A7,0x0840,0x1861,0x2802,0x3823,0xC9CC,0xD9ED,0xE98E,0xF9AF,0x8948,0x9969,
		0xA90A,0xB92B,0x5AF5,0x4AD4,0x7AB7,0x6A96,0x1A71,0x0A50,0x3A33,0x2A12,0xDBFD,0xCBDC,0xFBBF,
		0xEB9E,0x9B79,0x8B58,0xBB3B,0xAB1A,0x6CA6,0x7C87,0x4CE4,0x5CC5,0x2C22,0x3C03,0x0C60,0x1C41,
		0xEDAE,0xFD8F,0xCDEC,0xDDCD,0xAD2A,0xBD0B,0x8D68,0x9D49,0x7E97,0x6EB6,0x5ED5,0x4EF4,0x3E13,
		0x2E32,0x1E51,0x0E70,0xFF9F,0xEFBE,0xDFDD,0xCFFC,0xBF1B,0xAF3A,0x9F59,0x8F78,0x9188,0x81A9,
		0xB1CA,0xA1EB,0xD10C,0xC12D,0xF14E,0xE16F,0x1080,0x00A1,0x30C2,0x20E3,0x5004,0x4025,0x7046,
		0x6067,0x83B9,0x9398,0xA3FB,0xB3DA,0xC33D,0xD31C,0xE37F,0xF35E,0x02B1,0x1290,0x22F3,0x32D2,
		0x4235,0x5214,0x6277,0x7256,0xB5EA,0xA5CB,0x95A8,0x8589,0xF56E,0xE54F,0xD52C,0xC50D,0x34E2,
		0x24C3,0x14A0,0x0481,0x7466,0x6447,0x5424,0x4405,0xA7DB,0xB7FA,0x8799,0x97B8,0xE75F,0xF77E,
		0xC71D,0xD73C,0x26D3,0x36F2,0x0691,0x16B0,0x6657,0x7676,0x4615,0x5634,0xD94C,0xC96D,0xF90E,
		0xE92F,0x99C8,0x89E9,0xB98A,0xA9AB,0x5844,0x4865,0x7806,0x6827,0x18C0,0x08E1,0x3882,0x28A3,
		0xCB7D,0xDB5C,0xEB3F,0xFB1E,0x8BF9,0x9BD8,0xABBB,0xBB9A,0x4A75,0x5A54,0x6A37,0x7A16,0x0AF1,
		0x1AD0,0x2AB3,0x3A92,0xFD2E,0xED0F,0xDD6C,0xCD4D,0xBDAA,0xAD8B,0x9DE8,0x8DC9,0x7C26,0x6C07,
		0x5C64,0x4C45,0x3CA2,0x2C83,0x1CE0,0x0CC1,0xEF1F,0xFF3E,0xCF5D,0xDF7C,0xAF9B,0xBFBA,0x8FD9,
		0x9FF8,0x6E17,0x7E36,0x4E55,0x5E74,0x2E93,0x3EB2,0x0ED1,0x1EF0);

       	crc = iv(crc);
	for(var i=0; i<str.length; i++)
		crc = crc16Tab[((crc>>8)^str.charCodeAt(i))&0xFF]^((crc<<8)&0xFFFF);
	return(crc);
}

/**
 * Split plain text into DOM nodes, with every http(s) run turned into a link.
 *
 * The text is never parsed as markup: non-url runs become text nodes and the
 * anchors are built attribute by attribute, so nothing the text contains can
 * become an element or an attribute. The pattern matches only http and https,
 * which is the scheme allowlist -- no other scheme can reach an href here.
 */
function linkifyToNodes(text)
{
	var nodes = [], pattern = /https?:\/\/[^\s<>"']+/g, last = 0, match;
	text = (text === null || text === undefined) ? '' : String(text);
	while((match = pattern.exec(text)) !== null)
	{
		if(match.index > last)
			nodes.push(document.createTextNode(text.substring(last,match.index)));
		nodes.push($("<a>")
			.attr({ href: match[0], target: "_blank", rel: "noopener noreferrer" })
			.text(match[0])[0]);
		last = pattern.lastIndex;
	}
	if(last < text.length)
		nodes.push(document.createTextNode(text.substring(last)));
	return(nodes);
}

function strip_tags(input, allowed)
{
	allowed = (((allowed || '') + '')
      		.toLowerCase()
		.match(/<[a-z][a-z0-9]*>/g) || [])
		.join('');
	var tags = /<\/?([a-z][a-z0-9]*)\b[^>]*>/gi,
		commentsAndPhpTags = /<!--[\s\S]*?-->|<\?(?:php)?[\s\S]*?\?>/gi;
	return input.replace(commentsAndPhpTags, '').replace(tags, function($0, $1)
	{
		return allowed.indexOf('<' + $1.toLowerCase() + '>') > -1 ? $0 : '';
    	});
}

/**
 * Whether rtorrent will accept an open files / HTTP connections pair.
 *
 * The socket manager hands the configurable categories a fixed budget and
 * refuses the whole write when a recompute would exceed it, so the pair has to
 * be checked together rather than field by field.
 *
 * @param {number} budget what the two fields may total, 0 when rtorrent does not report it
 * @param {number} files requested maximum number of open files
 * @param {number} http requested maximum number of open HTTP connections
 * @returns {boolean} true when the pair fits, or when there is no budget to check against
 */
function socketAllocationFits(budget, files, http)
{
	if(!iv(budget))
		return true;
	return((iv(files) + iv(http)) <= iv(budget));
}

/**
 * Decide whether an address that came from a remote source may be opened.
 *
 * javascript: and data: addresses run in this origin, so an address taken from
 * a feed, a search result or a saved look-at template cannot be handed to
 * window.open() as it stands. Parsing it the way the browser will and then
 * allowing only the schemes those sources legitimately use refuses both, along
 * with every scheme that addresses something other than a web resource.
 *
 * @param {*} url the address to check
 * @returns {boolean} true when it is one of the allowed schemes
 */
function isExternalURL(url)
{
	// An empty or blank string resolves to the page itself, which is not an
	// external address at all.
	if((typeof url !== "string") || (url.trim() === ""))
		return(false);
	try {
		// Resolved against the page, which is what window.open() would do.
		return(["http:", "https:", "ftp:", "ftps:", "magnet:"]
			.indexOf(new URL(url, document.baseURI).protocol) >= 0);
	} catch(e) {
		return(false);
	}
}

/**
 * Open an address in a new tab that holds no handle back to this one.
 *
 * Without "noopener" the page that opens keeps window.opener, and a window
 * handle carries the right to navigate the window it names whatever origin
 * holds it. So a feed item, a search destination or an address lookup could
 * send the tab ruTorrent is logged in to wherever it liked, with nothing shown
 * to the user but a second tab opening. The feature is what severs that; a
 * browser too old to know it hands back a window instead of null, and the
 * handle is cleared on that by hand.
 *
 * @param {string} url the address to open
 * @returns {Window|null} whatever window.open() gave back
 */
function openInNewTab(url)
{
	const opened = window.open(url, "_blank", "noopener");
	if(opened)
	{
		try { opened.opener = null; } catch(e) {}
	}
	return(opened);
}

/**
 * Open an address that came from a remote source in a new tab, if it is one
 * this may open at all.
 *
 * The string is handed to window.open() exactly as given rather than in its
 * parsed form, so nothing about the address is rewritten on the way.
 *
 * @param {*} url the address to open
 * @returns {boolean} true when a tab was asked for, false when it was refused
 */
function openExternalURL(url)
{
	if(!isExternalURL(url))
		return(false);
	openInNewTab(url);
	return(true);
}

if (!window.requestIdleCallback) {
	// monkey patch requestIdleCallback (for Safari)
	window.requestIdleCallback = function(func, _) {
		return setTimeout(() => func({didTimeout: true, timeRemaining: () => 0}), 1);
	};
	window.cancelIdleCallback = clearTimeout;
}

// Caveat: doesn't work with Internet Explorer.
(function setBrowserTimezoneCookie()
{
	try {
		document.cookie = "browser_timezone="+Intl.DateTimeFormat().resolvedOptions().timeZone;
	} catch(e) {}
})();
