/*
 *      Link to rTorrent.
 *
 */

/**
 * @typedef {Object} StatusMask
 * @property {number} started
 * @property {number} paused
 * @property {number} checking
 * @property {number} hashing
 * @property {number} error
 */

/** @type {StatusMask} */
var dStatus = { started : 1, paused : 2, checking : 4, hashing : 8, error : 16 };

var theRequestManager =
{
	aliases: {},
	torrents: {},
	cid: 0,
        trt:
        {
		commands:
		[
			"d.get_hash=", "d.is_open=", "d.is_hash_checking=", "d.is_hash_checked=", "d.get_state=",
			"d.get_name=", "d.get_size_bytes=", "d.get_completed_chunks=", "d.get_size_chunks=", "d.get_bytes_done=",
			"d.get_up_total=", "d.get_ratio=", "d.get_up_rate=", "d.get_down_rate=", "d.get_chunk_size=",
			"d.get_custom1=", "d.get_peers_accounted=", "d.get_peers_not_connected=", "d.get_peers_connected=", "d.get_peers_complete=",
			"d.get_left_bytes=", "d.get_priority=", "d.get_state_changed=", "d.get_skip_total=", "d.get_hashing=",
			"d.get_chunks_hashed=", "d.get_base_path=", "d.get_creation_date=", "d.get_tracker_size=", "d.is_active=",
			"d.get_message=", "d.get_custom2=", "d.get_free_diskspace=", "d.is_private=", "d.is_multi_file=",
			"d.is_partially_done="
		],
		handlers: []
	},
	trk:
	{
		commands:
		[
		        "t.get_url=", "t.get_type=", "t.is_enabled=", "t.get_group=", "t.get_scrape_complete=",
			"t.get_scrape_incomplete=", "t.get_scrape_downloaded=",
			"t.get_normal_interval=", "t.get_scrape_time_last="
		],
		handlers: []
	},
	fls:
	{
		commands:
		[
			"f.get_path=", "f.get_completed_chunks=", "f.get_size_chunks=", "f.get_size_bytes=", "f.get_priority="
		],
		handlers: []
	},
	prs:
	{
		commands:
		[
			"p.get_id=", "p.get_address=", "p.get_client_version=", "p.is_incoming=", "p.is_encrypted=",
			"p.is_snubbed=", "p.get_completed_percent=", "p.get_down_total=", "p.get_up_total=", "p.get_down_rate=",
			"p.get_up_rate=", "p.get_id_html=", "p.get_peer_rate=", "p.get_peer_total=", "p.get_port="
		],
		handlers: []
	},
	ttl:
	{
		commands:
		[
			"get_up_total", "get_down_total", "get_upload_rate", "get_download_rate"
		],
		handlers: []
	},
	opn:
	{
		commands:
		[
			"network.http.current_open", "network.open_sockets"
		],
		handlers: []
	},
	prp:
	{
		commands:
		[
			"d.get_peer_exchange", "d.get_peers_max", "d.get_peers_min", "d.get_tracker_numwant", "d.get_uploads_max",
			"d.is_private", "d.get_connection_seed"
		],
		handlers: []
	},
	stg:
	{
		commands:
		[
			"check_hash", "bind", "dht_port", "directory", "download_rate",
			"hash_interval", "hash_max_tries", "hash_read_ahead", "http_cacert", "http_capath",
			"http_proxy", "ip", "max_downloads_div", "max_downloads_global", "max_file_size",
			"max_memory_usage", "max_open_files", "max_open_http", "max_peers", "max_peers_seed",
			"max_uploads", "max_uploads_global", "min_peers_seed", "min_peers", "peer_exchange",
			"port_open", "upload_rate", "port_random", "port_range", "preload_min_size",
			"preload_required_rate", "preload_type", "proxy_address", "receive_buffer_size", "safe_sync",
			"scgi_dont_route", "send_buffer_size", "session", "session_lock", "session_on_completion",
			"split_file_size", "split_suffix", "timeout_safe_sync", "timeout_sync", "tracker_numwant",
			"use_udp_trackers", "max_uploads_div", "max_open_sockets"
		],
		handlers: []
	},
	init: function()
	{
	        var self = this;
		$.each( ["trt","trk", "fls", "prs", "ttl", "opn", "prp", "stg"], function(ndx,cmd)
		{
			self[cmd].count = self[cmd].commands.length;
		});
	},
	addRequest: function( system, command, responseHandler )
	{
		this[system].handlers.push( { ndx: command ? this[system].commands.length : null, response: responseHandler } );
		if(command)
		        this[system].commands.push(command);
	        return(this[system].handlers.length-1);
	},
	onResponse: function(reqType, values, ...args)
	{
		// call all handlers for the response type with response data
		for (const handler of this[reqType].handlers) {
			if (handler)
				handler.response(...args, (handler.ndx===null) ? null : values[handler.ndx]);
		}
	},
	removeRequest: function( system, id )
	{
		this[system].handlers[id] = null;
	},
	map: function(cmd,no)
	{
		if(!$type(no))
		{
			var add = '';
			if(cmd.length && (cmd[cmd.length-1]=='='))
			{
				cmd = cmd.substr(0,cmd.length-1);
				add = '=';
			}
			return(this.aliases[cmd] ? this.aliases[cmd].name+add : cmd+add);
		}
		return( this.map(this[cmd].commands[no]) );
	},
	// See rTorrentSettings::getSocketAllocCategory() in php/settings.php.
	getSocketAllocCategory: function( name )
	{
		if(theWebUI.systemInfo.rTorrent.iVersion<0x1013)
			return(null);
		if(name=="nmax_open_files")
			return("files");
		if(name=="nmax_open_http")
			return("http");
		return(null);
	},
	patchCommand: function( cmd, name )
	{
		if(this.aliases[name] && this.aliases[name].prm)
			cmd.addParameter("string","");
	},
	patchRequest: function( commands )
	{
		for( var i in commands )
		{
			var cmd = commands[i];
			var prefix = '';
			if(cmd.command.indexOf('t.') === 0)
				prefix = ':t';
			else
			if(cmd.command.indexOf('p.') === 0)
				prefix = ':p';
			else
			if(cmd.command.indexOf('f.') === 0)
				prefix = ':f';
			if(prefix &&
				(cmd.params.length>1) &&
				(cmd.command.indexOf('.multicall')<0) &&
				(cmd.params[0].value.indexOf(':') < 0))
			{
				cmd.params[0].value = cmd.params[0].value+prefix+cmd.params[1].value;
				cmd.params.splice( 1, 1 );
			}
		}
	}
};

theRequestManager.init();

function rXMLRPCCommand( cmd )
{
	this.command = theRequestManager.map(cmd);
	this.params = new Array();
	theRequestManager.patchCommand( this, cmd );
}

rXMLRPCCommand.prototype.addParameter = function(aType,aValue)
{
	this.params.push( {type : aType, value : aValue} );
}

// The text of an XMLRPC <i8> for a number or a numeric string, rounded half
// away from zero as php/xmlrpc.php rounds it, or null if it is not a finite
// number within 64 bits. "1.5", "1e400" or "abc" written into an <i8> as they
// stand is not an integer, and the daemon cannot read the request.
function xmlrpcInteger(value)
{
	var n = NaN;
	if(typeof(value) == "number")
		n = value;
	else
	if((typeof(value) == "string") && (value.trim() !== ""))
		n = Number(value);
	if(!isFinite(n))
		return(null);
	n = (n<0) ? -Math.round(-n) : Math.round(n);
	// -2^63 and 2^63 are exact as doubles; the largest below 2^63 is 2^63-1024.
	if((n < -9223372036854775808) || (n >= 9223372036854775808))
		return(null);
	return(n.toFixed(0));
}

function rTorrentStub( URI )
{
	this.action = "none";
	this.hashes = new Array();
	this.ss = new Array();
	this.vs = new Array();
	this.listRequired = false;
	this.content = null;
	this.mountPoint = theURLs.XMLRPCMountPoint;
	this.faultString = [];
	/* Remove 'charset=UTF-8' due to bug in rtorrent.
	 * https://github.com/Novik/ruTorrent/issues/2879
	 * https://github.com/rakshasa/rtorrent/issues/1444#issuecomment-2847868158
	 */
	this.contentType = "text/xml";
	this.dataType = "xml";
	this.method = "POST";
	this.ifModified = false;
	this.cache = false;

	var loc = URI.indexOf("?");
	if(loc>=0)
		URI = URI.substr(loc);
	this.URI = URI;
	if(URI.indexOf("?list=1")==0)
	{
		this.action = "list";
	}
	else
	{
		var vars = URI.split("&");
		for(var i=0; i<vars.length; i++)
		{
			var parts = vars[i].split("=");
			if(parts[0]=="?action")
				this.action = parts[1];
			else
			if(parts[0]=="hash")
				this.hashes.push(parts[1]);
			else
			if(parts[0]=="s" || parts[0]=="p")
				this.ss.push(parts[1]);
			else
			if(parts[0]=="v" || parts[0]=="f")
				this.vs.push(parts[1]);
			else
			if(parts[0]=="list")
				this.listRequired = true;
		}
	}
	this.commands = new Array();
	if(eval('typeof(this.'+this.action+') != "undefined"'))
		eval("this."+this.action+"()");
	this.commandOffset = 0;
	this.allHashes = this.hashes;
	theRequestManager.patchRequest( this.commands );
	if(this.commands.length>0)
		this.makeNextMultiCall();
}

rTorrentStub.prototype.getfiles = function()
{
	var cmd = new rXMLRPCCommand("f.multicall");
	cmd.addParameter("string",this.hashes[0]);
	cmd.addParameter("string","");
	for( var i in theRequestManager.fls.commands )
		cmd.addParameter("string",theRequestManager.map("fls",i));
	this.commands.push( cmd );
}

rTorrentStub.prototype.getpeers = function()
{
	var cmd = new rXMLRPCCommand("p.multicall");
	cmd.addParameter("string",this.hashes[0]);
	cmd.addParameter("string","");
	for( var i in theRequestManager.prs.commands )
		cmd.addParameter("string",theRequestManager.map("prs",i));
	this.commands.push( cmd );
}

rTorrentStub.prototype.getTrackerStatusCommands = function()
{
	// The optional getters follow the existing plugin fields in both gateways.
	this.trackerStatusOffset = theRequestManager.trk.commands.length;
	this.trackerStatusCommands = theWebUI.systemInfo?.rTorrent?.trackerStatusCommands ?? [];
	return this.trackerStatusCommands.map((name) => name + "=");
}

// A daemon replaced by an older build while the page is open lacks getters it
// listed at load. A fault naming one of them drops them for the rest of the page.
rTorrentStub.prototype.dropTrackerStatusCommands = function(fault)
{
	const commands = this.trackerStatusCommands;
	if ((this.action !== "gettrackers") || !commands?.length || (typeof fault !== "string") ||
		!fault.includes("does not exist") || !commands.some((name) => fault.includes('"' + name + '"')))
		return(false);
	theWebUI.systemInfo.rTorrent.trackerStatusCommands = [];
	return(true);
}

rTorrentStub.prototype.gettrackers = function()
{
	var cmd = new rXMLRPCCommand("t.multicall");
	cmd.addParameter("string",this.hashes[0]);
	cmd.addParameter("string","");
	for( var i in theRequestManager.trk.commands )
		cmd.addParameter("string",theRequestManager.map("trk",i));
	for(const command of this.getTrackerStatusCommands())
		cmd.addParameter("string", command);
	this.commands.push( cmd );
}

rTorrentStub.prototype.getalltrackers = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("t.multicall");
		cmd.addParameter("string",this.hashes[i]);
		cmd.addParameter("string","");
		for( var j in theRequestManager.trk.commands )
			cmd.addParameter("string",theRequestManager.map("trk",j));
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.settrackerstate = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		var cmd = new rXMLRPCCommand("t.set_enabled");
		cmd.addParameter("string",this.hashes[0]);
		cmd.addParameter("i4",this.vs[i]);
		cmd.addParameter("i4",this.ss[0]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.list = function()
{
	var cmd = new rXMLRPCCommand("d.multicall");
	cmd.addParameter("string","main");
	for( var i in theRequestManager.trt.commands )
	{
		if(!theWebUI.settings["webui.needmessage"] && (theRequestManager.trt.commands[i]=="d.get_message="))
			cmd.addParameter("string",theRequestManager.map("d.get_custom5="));
		else
			cmd.addParameter("string",theRequestManager.map("trt",i));
	}
	this.commands.push( cmd );
}

rTorrentStub.prototype.setuisettings = function()
{
	// encodeURIComponent is called inside webui.js to avoid injection
	this.content = "v="+this.vs[0];
	this.mountPoint = theURLs.SetSettingsURL;
	this.contentType = "application/x-www-form-urlencoded";
	this.dataType = "text";
}

rTorrentStub.prototype.getuisettings = function()
{
	this.mountPoint = theURLs.GetSettingsURL;
	this.dataType = "json";
	this.method = 'GET';
}

rTorrentStub.prototype.getplugins = function()
{
	this.mountPoint = theURLs.GetPluginsURL;
	this.dataType = "script";
	this.cache = true;
	this.method = 'GET';
}

rTorrentStub.prototype.doneplugins = function()
{
	this.mountPoint = theURLs.GetDonePluginsURL;
	this.dataType = "script";
	this.content = "cmd="+encodeURIComponent(this.ss[0]);
	this.contentType = "application/x-www-form-urlencoded";
	for(var i=0; i<this.hashes.length; i++)
		this.content += ("&plg="+encodeURIComponent(this.hashes[i]));
}

rTorrentStub.prototype.recheck = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.check_hash");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.setsettings = function()
{
	var socketCategories = [];
	for(var i=0; i<this.vs.length; i++)
	{
		var prmType = "string";
		var prm = this.vs[i];
		if(this.ss[i].charAt(0)=='n')
		{
			prmType = "i8";
			// Empty stays empty, and so does a value with no integer text:
			// the daemon refuses an empty <i8> as a fault, which is the
			// outcome such a value should have.
			if((prm !== "") && (this.ss[i]!="ndht"))
			{
				var text = xmlrpcInteger(prm);
				prm = (text===null) ? "" : text;
			}
		}
		var cmd = null;
		var socketAlloc = theRequestManager.getSocketAllocCategory(this.ss[i]);
		if(this.ss[i]=="ndht")
		{
			if(prm==0)
				prm = "disable";
			else
				prm = "auto";
			prmType = "string";
			cmd = new rXMLRPCCommand('dht.mode.set');
			cmd.addParameter("string",'');
		}
		else
		if(socketAlloc!==null)
		{
			var minCmd = new rXMLRPCCommand("system.sockets."+socketAlloc+".min_alloc.set");
			minCmd.addParameter("string",'');
			minCmd.addParameter(prmType,prm);
			this.commands.push( minCmd );
			cmd = new rXMLRPCCommand("system.sockets."+socketAlloc+".max_alloc.set");
			cmd.addParameter("string",'');
			if(socketCategories.indexOf(socketAlloc)<0)
				socketCategories.push(socketAlloc);
		}
		else
			cmd = new rXMLRPCCommand('set_'+this.ss[i].substr(1));
		cmd.addParameter(prmType,prm);
		this.commands.push( cmd );
	}
	// The staged min_alloc/max_alloc values only take effect once the socket
	// manager recomputes its allocation. Send it once per batch.
	if(socketCategories.length)
	{
		// Reads lead this multicall, so a rejected later member can restore the
		// allocation in effect before this browser changed either bound.
		var reads = [];
		for(var c=0; c<socketCategories.length; c++)
		{
			reads.push(new rXMLRPCCommand("system.sockets."+socketCategories[c]+".min_alloc"));
			reads.push(new rXMLRPCCommand("system.sockets."+socketCategories[c]+".max_alloc"));
		}
		this.socketAllocCategories = socketCategories;
		this.commands = reads.concat(this.commands);
		this.commands.push( new rXMLRPCCommand("system.sockets.adjust_alloc") );
	}
}

rTorrentStub.prototype.finishSetsettingsFailure = function()
{
	if($type(this.onSetsettingsFailure)=="function")
	{
		var callback = this.onSetsettingsFailure;
		this.onSetsettingsFailure = null;
		callback();
	}
}

rTorrentStub.prototype.finishSocketRestore = function()
{
	if($type(this.onSocketRestoreFinished)=="function")
	{
		var callback = this.onSocketRestoreFinished;
		this.onSocketRestoreFinished = null;
		callback();
	}
}

rTorrentStub.prototype.finishXMLFailure = function()
{
	if($type(this.onXMLFailure)=="function")
	{
		var callback = this.onXMLFailure;
		this.onXMLFailure = null;
		callback();
	}
}

rTorrentStub.prototype.finishIndeterminateFailure = function()
{
	if($type(this.onIndeterminateFailure)=="function")
	{
		var callback = this.onIndeterminateFailure;
		this.onIndeterminateFailure = null;
		callback();
		return(true);
	}
	return(false);
}

rTorrentStub.prototype.setsettingsParseXML = function(xml)
{
	if(this.socketAllocCategories)
	{
		var categories = this.socketAllocCategories;
		if(!this.savedSocketAlloc)
		{
			var values = this.getXMLValues(xml, 2, 1)[0];
			if(values && (values.length>=2*categories.length))
			{
				var bounds = values.slice(0,2*categories.length);
				if(!bounds.some(function(bound) { return(!(/^\d+$/).test(bound)); }))
					this.savedSocketAlloc = bounds;
			}
		}
		if(this.isError())
		{
			// A restore is asynchronous; complete failure recovery only after its
			// response so this WebUI cannot start another Save against stale bounds.
			this.socketAllocCategories = null;
			if(this.savedSocketAlloc)
			{
				var restore = "";
				for(var i=0; i<categories.length; i++)
					restore+=("&s="+categories[i]+"&v="+this.savedSocketAlloc[2*i]+","+this.savedSocketAlloc[2*i+1]);
				var restoreStub = new rTorrentStub("?action=restoresocketalloc"+restore);
				restoreStub.onSocketRestoreFinished = this.finishSetsettingsFailure.bind(this);
				restoreStub.onIndeterminateFailure = this.finishIndeterminateFailure.bind(this);
				restoreStub.onXMLFailure = restoreStub.finishSocketRestore.bind(restoreStub);
				var finishRestoreError = function(status, text)
				{
					if($type(theWebUI.error)=="function")
						theWebUI.error(status, text);
					restoreStub.finishSocketRestore();
				};
				Ajax(restoreStub, true, restoreStub.finishSocketRestore.bind(restoreStub),
					restoreStub.finishSocketRestore.bind(restoreStub), finishRestoreError);
				return(xml);
			}
		}
	}
	if(this.isError())
		this.finishSetsettingsFailure();
	return(xml);
}

rTorrentStub.prototype.restoresocketallocParseXML = function(xml)
{
	this.finishSocketRestore();
	return(xml);
}

rTorrentStub.prototype.restoresocketalloc = function()
{
	for(var i=0; i<this.ss.length; i++)
	{
		var bounds = this.vs[i].split(",");
		var minCmd = new rXMLRPCCommand("system.sockets."+this.ss[i]+".min_alloc.set");
		minCmd.addParameter("string",'');
		minCmd.addParameter("i8",bounds[0]);
		this.commands.push( minCmd );
		var maxCmd = new rXMLRPCCommand("system.sockets."+this.ss[i]+".max_alloc.set");
		maxCmd.addParameter("string",'');
		maxCmd.addParameter("i8",bounds[1]);
		this.commands.push( maxCmd );
	}
	this.commands.push( new rXMLRPCCommand("system.sockets.adjust_alloc") );
}

rTorrentStub.prototype.getsettings = function()
{
	this.commands.push(new rXMLRPCCommand("dht_statistics"));
	for( var cmd in theRequestManager.stg.commands )
		this.commands.push(new rXMLRPCCommand('get_'+theRequestManager.stg.commands[cmd]));
}

rTorrentStub.prototype.start = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.open");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
		cmd = new rXMLRPCCommand("d.start");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.stop = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.stop");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
		cmd = new rXMLRPCCommand("d.close");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.updateTracker = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.tracker_announce");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.pause = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.stop");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.unpause = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.start");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.remove = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.erase");
		cmd.addParameter("string",this.hashes[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.dsetprio = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.set_priority");
		cmd.addParameter("string",this.hashes[i]);
		cmd.addParameter("i4",this.vs[0]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.setprio = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		var cmd = new rXMLRPCCommand("f.set_priority");
		cmd.addParameter("string",this.hashes[0]);
		cmd.addParameter("i4",this.vs[i]);
		cmd.addParameter("i4",this.ss[0]);
		this.commands.push( cmd );
	}
	cmd = new rXMLRPCCommand("d.update_priorities");
	cmd.addParameter("string",this.hashes[0]);
	this.commands.push( cmd );
}

rTorrentStub.prototype.setprioritize = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		switch(this.ss[0])
		{
			case '0':
			{
				var cmd = new rXMLRPCCommand( "f.prioritize_first.disable" );
				cmd.addParameter("string",this.hashes[0]+":f"+this.vs[i]);
				this.commands.push( cmd );
				cmd = new rXMLRPCCommand( "f.prioritize_last.disable" );
				cmd.addParameter("string",this.hashes[0]+":f"+this.vs[i]);
				this.commands.push( cmd );
				break;
			}
			case '1':
			{
				cmd = new rXMLRPCCommand( "f.prioritize_first.enable" );
				cmd.addParameter("string",this.hashes[0]+":f"+this.vs[i]);
				this.commands.push( cmd );
				cmd = new rXMLRPCCommand( "f.prioritize_last.disable" );
				cmd.addParameter("string",this.hashes[0]+":f"+this.vs[i]);
				this.commands.push( cmd );
				break;
			}
			case '2':
			{
				cmd = new rXMLRPCCommand( "f.prioritize_first.disable" );
				cmd.addParameter("string",this.hashes[0]+":f"+this.vs[i]);
				this.commands.push( cmd );
				cmd = new rXMLRPCCommand( "f.prioritize_last.enable" );
				cmd.addParameter("string",this.hashes[0]+":f"+this.vs[i]);
				this.commands.push( cmd );
				break;
			}
		}
	}
	cmd = new rXMLRPCCommand("d.update_priorities");
	cmd.addParameter("string",this.hashes[0]);
	this.commands.push( cmd );
}

rTorrentStub.prototype.setlabel = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("d.set_custom1");
		cmd.addParameter("string",this.hashes[i]);
		cmd.addParameter("string",this.vs[0]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.gettotal = function()
{
	for(var i in theRequestManager.ttl.commands)
		this.commands.push( new rXMLRPCCommand(theRequestManager.ttl.commands[i]) );
}

rTorrentStub.prototype.getopen = function()
{
	this.commands = this.commands.concat(
		theRequestManager.opn.commands.map(cmd => new rXMLRPCCommand(cmd))
	);
	if (theWebUI.systemInfo.rTorrent.apiVersion >= 11)
		this.commands.push(new rXMLRPCCommand('network.open_files'));
}

rTorrentStub.prototype.getprops = function()
{
	for(var i in theRequestManager.prp.commands)
	{
		var cmd = new rXMLRPCCommand(theRequestManager.prp.commands[i]);
		cmd.addParameter("string",this.hashes[0]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.setprops = function()
{
	var cmd = null;
	for(var i=0; i<this.ss.length; i++)
	{
		if(this.ss[i]=="superseed")
		{
        		var conn = (this.vs[i]!=0) ? "initial_seed" : "seed";
			cmd = new rXMLRPCCommand("branch");
			cmd.addParameter("string",this.hashes[0]);
			cmd.addParameter("string",theRequestManager.map("d.is_active="));
			cmd.addParameter("string",theRequestManager.map("cat")+
				'=$'+theRequestManager.map("d.stop=")+
				',$'+theRequestManager.map("d.close=")+
				',$'+theRequestManager.map("d.set_connection_seed=")+conn+
				',$'+theRequestManager.map("d.open=")+
				',$'+theRequestManager.map("d.start="));
			cmd.addParameter("string",theRequestManager.map("d.set_connection_seed=")+conn);
		}
		else
		{
			if(this.ss[i]=="ulslots")
				cmd = new rXMLRPCCommand("d.set_uploads_max");
			else
			if(this.ss[i]=="pex")
				cmd = new rXMLRPCCommand("d.set_peer_exchange");
			else
				cmd = new rXMLRPCCommand("d.set_"+this.ss[i]);
			cmd.addParameter("string",this.hashes[0]);
			cmd.addParameter("i4",this.vs[i]);
		}
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.setulrate = function()
{
	var cmd = new rXMLRPCCommand("set_upload_rate");
	cmd.addParameter("string",this.ss[0]);
	this.commands.push( cmd );
}

rTorrentStub.prototype.setdlrate = function()
{
	var cmd = new rXMLRPCCommand("set_download_rate");
	cmd.addParameter("string",this.ss[0]);
	this.commands.push( cmd );
}

rTorrentStub.prototype.snub = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		var cmd = new rXMLRPCCommand("p.snubbed.set");
		cmd.addParameter("string",this.hashes[0]+":p"+this.vs[i]);
                cmd.addParameter("i4",1);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.unsnub = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		var cmd = new rXMLRPCCommand("p.snubbed.set");
		cmd.addParameter("string",this.hashes[0]+":p"+this.vs[i]);
                cmd.addParameter("i4",0);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.ban = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		var cmd = new rXMLRPCCommand("p.banned.set");
		cmd.addParameter("string",this.hashes[0]+":p"+this.vs[i]);
                cmd.addParameter("i4",1);
		this.commands.push( cmd );
		cmd = new rXMLRPCCommand("p.disconnect");
		cmd.addParameter("string",this.hashes[0]+":p"+this.vs[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.kick = function()
{
	for(var i=0; i<this.vs.length; i++)
	{
		var cmd = new rXMLRPCCommand("p.disconnect");
		cmd.addParameter("string",this.hashes[0]+":p"+this.vs[i]);
		this.commands.push( cmd );
	}
}

rTorrentStub.prototype.addpeer = function()
{
	var cmd = new rXMLRPCCommand("add_peer");
	cmd.addParameter("string",this.hashes[0]);
	cmd.addParameter("string",decodeURIComponent(this.vs[0]));
	this.commands.push( cmd );
}

rTorrentStub.prototype.createqueued = function()
{
	for(var i=0; i<this.hashes.length; i++)
	{
		var cmd = new rXMLRPCCommand("f.multicall");
		cmd.addParameter("string",this.hashes[i]);
		cmd.addParameter("string","");
		cmd.addParameter("string",theRequestManager.map("f.set_create_queued=")+'0');
		cmd.addParameter("string",theRequestManager.map("f.set_resize_queued=")+'0');
		this.commands.push( cmd );
	}

}

rTorrentStub.prototype.makeNextMultiCall = function()
{
	this.content = '<?xml version="1.0" encoding="UTF-8"?><methodCall><methodName>';
	if(this.commandOffset == this.commands.length - 1)
	{
		var cmd = this.commands[this.commandOffset++];
	        this.content+=(cmd.command+'</methodName><params>');
	        for(var i=0; i<cmd.params.length; i++)
	        {
	        	var prm = cmd.params[i];
			this.content += ('<param><value><'+prm.type+'>'+prm.value+
				'</'+prm.type+'></value></param>');
	        }
	        cmd = null;
	}
	else
	{
		// fragmentation of xml command (Content-Length must be <2MB for rtorrent 0.9.8)
		var maxContentSize = 2 << (20 + 3*(theWebUI.systemInfo.rTorrent.apiVersion>=11));
		this.content+='system.multicall</methodName><params><param><value><array><data>';
		this.hashes = [];
		for(; this.commandOffset < this.commands.length; this.commandOffset++)
		{
			cmd = this.commands[this.commandOffset];
			var cmd_string=('<value><struct><member><name>methodName</name><value><string>'+
				cmd.command+'</string></value></member><member><name>params</name><value><array><data>');
			for(var j=0; j<cmd.params.length; j++)
			{
				prm = cmd.params[j];
				cmd_string += ('<value><'+prm.type+'>'+
					prm.value+'</'+prm.type+'></value>');
			}
			cmd_string+="</data></array></value></member></struct></value>";
			if (this.hashes.length > 0 && this.content.length + cmd_string.length + 31 + 22 > maxContentSize)
				break;
			this.content+=cmd_string;
			this.hashes.push(this.allHashes[this.commandOffset])
			cmd_string = null;
			cmd = null;
		}
		this.content+='</data></array></value></param>';
	}
	this.content += '</params></methodCall>';
}

rTorrentStub.prototype.getXMLValue = function(values,i)
{
        var ret = "";
	if(values && values.length && (values.length>i))
	{
		var value = values[i];
		var el = value.childNodes[0];
		while(!el.tagName)
			el = el.childNodes[0];
		ret = $type(el.textContent) ? el.textContent.trim() :
			el.childNodes.length ?
			el.childNodes[0].data : "";
	}
	return((ret==null) ? "" : ret);
}

rTorrentStub.prototype.processAction = function(actionSuffix, data)
{
	const parseFunc = this.action+actionSuffix;
	return parseFunc in this ? this[parseFunc](data) : data;
}

// An XMLRPC fault delivered with an error status names the reason in faultString.
// The envelope around it is not something to show a person, so hand back the
// sentence; a body that is not a fault is returned as it came.
function getXMLRPCFaultString(text)
{
	if((typeof(text) != "string") || (text.indexOf("faultString") < 0))
		return(text);
	var doc = null;
	try { doc = $.parseXML(text); } catch(e) { return(text); }
	if(!doc)
		return(text);
	var names = doc.getElementsByTagName("name");
	for(var i=0; i<names.length; i++)
		if(names[i].childNodes[0] && (names[i].childNodes[0].data == "faultString"))
		{
			var values = names[i].parentNode.getElementsByTagName("value");
			if(values.length)
				return($(values[0]).text());
		}
	return(text);
}

// plugins/httprpc/action.php names the daemon's state in X-rTorrent-State on the
// one answer that establishes it, and says "unreachable" there. Reading it out of
// band leaves the sentence in the body to the reader, in whatever language it is
// written, and tells that answer apart from every other 500 a door can send.
function rTorrentStateHeader(jqXHR)
{
	return(jqXHR.getResponseHeader("X-rTorrent-State"));
}

function decodeXMLEntities(s)
{
	if (s.indexOf('&') === -1) return s;
	return s.replace(/&(?:#(\d+)|#x([0-9a-fA-F]+)|([a-zA-Z]+));/g, function(m, dec, hex, named) {
		if (dec) return String.fromCodePoint(parseInt(dec, 10));
		if (hex) return String.fromCodePoint(parseInt(hex, 16));
		switch (named) {
			case 'amp': return '&';
			case 'lt': return '<';
			case 'gt': return '>';
			case 'quot': return '"';
			case 'apos': return "'";
			default: return m;
		}
	});
}

function parseListXMLString(xmlStr)
{
	const torrents = {};
	const outerData = xmlStr.indexOf('<data>');
	if (outerData !== -1) {
		let pos = outerData + 6;
		const len = xmlStr.length;
		while (pos < len) {
			const rowStart = xmlStr.indexOf('<data>', pos);
			if (rowStart === -1) break;
			const rowEnd = xmlStr.indexOf('</data>', rowStart + 6);
			if (rowEnd === -1) break;
			pos = rowEnd + 7;
			let p = rowStart + 6;
			let hash = '';
			let row = null;
			while (p < rowEnd) {
				const vStart = xmlStr.indexOf('<value>', p);
				if (vStart === -1 || vStart >= rowEnd) break;
				const vEnd = xmlStr.indexOf('</value>', vStart + 7);
				if (vEnd === -1 || vEnd > rowEnd) break;
				p = vEnd + 8;
				// Extract inner tag content: <string>...</string>, <i8>...</i8>, <string/>, or raw text
				let innerStart = xmlStr.indexOf('<', vStart + 7);
				let val;
				if (innerStart === -1 || innerStart >= vEnd) {
					val = decodeXMLEntities(xmlStr.substring(vStart + 7, vEnd).trim());
				} else {
					const openEnd = xmlStr.indexOf('>', innerStart + 1);
					if (openEnd === -1 || openEnd >= vEnd || xmlStr.charCodeAt(openEnd - 1) === 47) {
						val = '';
					} else {
						const closeStart = xmlStr.indexOf('</', openEnd + 1);
						if (closeStart === -1 || closeStart >= vEnd) {
							val = '';
						} else {
							val = decodeXMLEntities(xmlStr.substring(openEnd + 1, closeStart).trim());
						}
					}
				}
				if (!row) {
					hash = val;
					row = [];
				} else {
					row.push(val);
				}
			}
			if (hash && row)
				torrents[hash] = row;
		}
	}
	const deleted = [];
	for (const hash in theRequestManager.torrents) {
		if (!(hash in torrents))
			deleted.push(hash);
	}
	return {
		t: torrents,
		cid: theRequestManager.cid,
		d: deleted,
	};
}

rTorrentStub.prototype.getResponse = function(data)
{
	var ret = "";
	let responseData = data;
	if(this.dataType=="xml")
	{
		if(!data)
			return(ret);
		// Fast linear string parser for XMLRPC list responses (avoids building 350k+ XML DOM nodes)
		if (typeof data === "string") {
			if (data.indexOf('<fault>') === -1 && data.indexOf('faultString') === -1 && this.action === "list") {
				responseData = parseListXMLString(data);
				if (!this.isError())
					ret = this.processAction('Response', responseData);
				return(ret);
			}
			data = $.parseXML(data);
			responseData = data;
			if (!data)
				return(ret);
		}
		var fault = data.getElementsByTagName('fault');
		if(fault && fault.length)
		{
			var names = data.getElementsByTagName('value');
			this.faultString.push("XMLRPC Error: "+this.getXMLValue(names,2)+" ["+this.action+"]");
			this.xmlRPCFault = true;
		}
		else
		{
			names = data.getElementsByTagName('name');
			if(names)
			{
				var memberFaults = [];
				for(var i=0; i<names.length; i++)
					if(names[i].childNodes[0].data=="faultString")
					{
						var values = names[i].parentNode.getElementsByTagName('value');
						memberFaults.push(this.getXMLValue(values,0));
					}
				if((this.action=="setsettings") && memberFaults.length)
				{
					var message = memberFaults[0];
					if(memberFaults.length>1)
						message+=" ("+(memberFaults.length-1)+" additional member fault"+
							((memberFaults.length>2) ? "s" : "")+")";
					this.faultString.push("XMLRPC Error: "+message+" ["+this.action+"]");
				}
				else
					for(var j=0; j<memberFaults.length; j++)
						this.faultString.push("XMLRPC Error: "+memberFaults[j]+" ["+this.action+"]");
			}
		}
		if(!this.xmlRPCFault)
			responseData = this.processAction('ParseXML', responseData);
	}
	if(!this.isError())
		ret = this.processAction('Response', responseData);
	return(ret);
}

rTorrentStub.prototype.getXMLValues = function(xml, step=1, offset=0)
{
	const datas = xml.getElementsByTagName('data');
	const dataValues = [];
	for (const data of datas) {
		const xmlValues = data.getElementsByTagName('value');
		const values = [];
		for (let i = offset; i < xmlValues.length; i+=step) {
			let el = xmlValues[i].childNodes[0];
			while(!el.tagName)
					el = el.childNodes[0];
			values.push( 'textContent' in el ? el.textContent.trim() :
					(el.childNodes.length ? el.childNodes[0].data : ''))
		}
		dataValues.push(values);
	}
	return dataValues;
}

rTorrentStub.prototype.setprioResponse = function(xml)
{
	return(this.hashes[0]);
}

rTorrentStub.prototype.setprioritizeResponse = function(xml)
{
	return(this.hashes[0]);
}

rTorrentStub.prototype.getpropsParseXML = function(xml)
{
	return this.getXMLValues(xml, 2, 1)[0];
}

rTorrentStub.prototype.getpropsResponse = function(values)
{
	var ret = {};
	var hash = this.hashes[0];
	ret[hash] =
	{
		pex: (values[5]!='0') ? -1 : values[0],
		peers_max: values[1],
		peers_min: values[2],
		tracker_numwant: values[3],
		ulslots: values[4],
		superseed: (values[6]=="initial_seed") ? 1 : 0
	};
	theRequestManager.onResponse('prp', values, hash, ret);
	return(ret);
}


rTorrentStub.prototype.gettotalParseXML = function(xml)
{
	return this.getXMLValues(xml, 2, 1)[0];
}

rTorrentStub.prototype.gettotalResponse = function(values)
{
	const ret = { UL: iv(values[0]), DL: iv(values[1]), rateUL: iv(values[2]), rateDL: iv(values[3]) };
	theRequestManager.onResponse('ttl', values, ret);
	return( ret );
}

rTorrentStub.prototype.getopenParseXML = function(xml)
{
	const values = this.getXMLValues(xml, 2, 1)[0];
	if (theWebUI.systemInfo.rTorrent.apiVersion < 11)
		values.push(-1);
	return values;
}

rTorrentStub.prototype.getopenResponse = function(values)
{
	const ret = { http: iv(values[0]), sock: iv(values[1]), fd: iv(values[values.length-1]) };
	theRequestManager.onResponse('opn', values, ret);
	return( ret );
}


rTorrentStub.prototype.getsettingsParseXML = function(xml)
{
	// map values as in plugins/httprpc/action.php
	const xmlValues = xml.getElementsByTagName('data')[0].getElementsByTagName('value');
	const offset = 2;
	const dhtInactiveValueNames = ['active', 'dht', 'throttle'];
	const dhtActiveValueNames = ['active', 'buckets', 'bytes_read', 'bytes_written', 'cycle', 'dht', 'errors_caught', 'errors_received', 'nodes', 'peers', 'peers_max', 'queries_received', 'queries_sent', 'replies_received', 'throttle', 'torrents'];

	const dht_active = this.getXMLValue(xmlValues, offset);
	const dhtValueNames = dht_active!='0' ? dhtActiveValueNames : dhtInactiveValueNames;
	const dht = this.getXMLValue(xmlValues, offset + dhtValueNames.indexOf('dht'));
	return [(dht=="auto") || (dht=="on") ? 1 : 0]
		.concat(this.getXMLValues(xml, 2, offset+dhtValueNames.length)[0]);
}

rTorrentStub.prototype.getsettingsResponse = function(values)
{
	var ret = {};
	ret.dht = values[0];
	for( var cmd=0; cmd<theRequestManager.stg.count; cmd++ )
	{
		var v = values[cmd+1];
		switch(theRequestManager.stg.commands[cmd])
		{
			case "hash_interval":
				v = iv(v)/1000;
				break;
			case "hash_read_ahead":
				v = iv(v)/1048576;
				break;
		}
		ret[theRequestManager.stg.commands[cmd]] = v;
	}
	theRequestManager.onResponse('stg', values.slice(1), ret);
	return(ret);
}

rTorrentStub.prototype.getfilesParseXML = function(xml)
{
	return this.getXMLValues(xml).slice(1);
}

rTorrentStub.prototype.getfilesResponse = function(values)
{
	var ret = {};
	var hash = this.hashes[0];
	ret[hash] = [];
	for(var j=0; j<values.length; j++)
	{
		var data = values[j];
		var fls = {};
		fls.name = data[0];
		fls.size = iv(data[3]);
		var get_size_chunks = iv(data[2]);	// f.get_size_chunks
		var get_completed_chunks = iv(data[1]);	// f.get_completed_chunks
		if(get_completed_chunks>get_size_chunks)
			get_completed_chunks = get_size_chunks;
		var get_completed_bytes = (get_size_chunks==0) ? 0 : fls.size/get_size_chunks*get_completed_chunks;
		fls.done = get_completed_bytes;
		fls.priority = data[4];

		theRequestManager.onResponse('fls', data, hash, ret);
		ret[hash].push(fls);
	}
	return(ret);
}

rTorrentStub.prototype.getpeersParseXML = function(xml)
{
	return this.getXMLValues(xml).slice(1);
}

rTorrentStub.prototype.getpeersResponse = function(values)
{
	var ret = {};
	for(var j=0;j<values.length;j++)
	{
		var data = values[j];
		var peer = {};
		peer.name = data[1];
		peer.ip = peer.name;
		var cv = data[2];
		var mycv = theBTClientVersion.get(data[11]);
		if((mycv.indexOf("Unknown")>=0) && (cv.indexOf("Unknown")<0))
			mycv = cv;
		peer.version = mycv;
		peer.flags = '';
		if(data[3]==1)			//	p.is_incoming
			peer.flags+='I';
		if(data[4]==1)			//	p.is_encrypted
			peer.flags+='E';
		peer.snubbed = 0;
		if(data[5]==1)			//	p.is_snubbed
		{
			peer.flags+='S';
			peer.snubbed = 1;
		}
		peer.done = iv(data[6]);		//	get_completed_percent
		peer.downloaded = iv(data[7]);		//	p.get_down_total
		peer.uploaded = iv(data[8]);		//	p.get_up_total
		peer.dl = iv(data[9]);			//	p.get_down_rate
		peer.ul = iv(data[10]);			//	p.get_up_rate
		peer.peerdl = iv(data[12]);		//	p.get_peer_rate
		peer.peerdownloaded = iv(data[13]);	//	p.get_peer_total
		peer.port = iv(data[14]);		//	p.get_port

		var id = data[0];

		theRequestManager.onResponse('prs', data, id, peer);
		ret[id] = peer;
	}
	return(ret);
}

rTorrentStub.prototype.gettrackersParseXML = function(xml)
{
	return this.getXMLValues(xml).slice(1);
}

rTorrentStub.prototype.gettrackersResponse = function(values)
{
	var ret = {};
	var hash = this.hashes[0];
	ret[hash] = [];
	for(var j=0;j<values.length;j++)
	{
		var data = values[j];
		var trk = {};
		trk.name = data[0];
		trk.type = data[1];
		trk.enabled = data[2];
		trk.group = data[3];
		trk.seeds = data[4];
		trk.peers = data[5];
		trk.downloaded = data[6];
		trk.interval = data[7];
		trk.last = data[8];

		const commands = this.trackerStatusCommands;
		if (commands?.length && data.length >= this.trackerStatusOffset + commands.length) {
			const status = Object.fromEntries(commands.map((command, i) => [command, data[this.trackerStatusOffset + i]]));
			const error = status["t.error_message"];
			const warning = status["t.warning_message"];

			if (iv(trk.enabled) === 0) {
				trk.state = "disabled";
				trk.status = theUILang.Disabled;
			}
			else if (!iv(status["t.success_counter"]) && !iv(status["t.failed_counter"])) {
				trk.state = "unannounced";
				trk.status = theUILang.trkNotAnnounced;
			}
			else if (iv(status["t.failed_time_last"]) > iv(status["t.success_time_last"])) {
				trk.state = "error";
				trk.status = error ? theUILang.Error + ": " + error : theUILang.Error;
			}
			else {
				trk.state = warning ? "warning" : "working";
				trk.status = warning ? theUILang.trkWarning + ": " + warning : theUILang.trkWorking;
			}
		}
		else if (!commands?.length)
			// Clears what a status column shows once the getters are dropped.
			trk.status = "";

		theRequestManager.onResponse('trk', data, hash, trk);

		ret[hash].push(trk);
	}
	return(ret);
}

rTorrentStub.prototype.getalltrackersParseXML = function(xml)
{
	const values = {};
	var allDatas = xml.getElementsByTagName('data');
	var delta = (this.hashes.length>1) ? 1 : 0;
	var cnt = delta;
	for( var i=0; i<this.hashes.length; i++)
	{
		const vs = this.getXMLValues(allDatas[cnt]);
		values[this.hashes[i]] = vs.slice(delta);
		cnt += vs.length + 1;
	}
	return values;
}

rTorrentStub.prototype.getalltrackersResponse = function(values)
{
	var ret = {};
	for( var hash in values )
	{
		ret[hash] = [];
		var torrent = values[hash];
		for(var j=0; j<torrent.length; j++)
		{
			var data = torrent[j];
			var trk = {};
			trk.name = data[0];
			trk.type = data[1];
			trk.enabled = data[2];
			trk.group = data[3];
			trk.seeds = data[4];
			trk.peers = data[5];
			trk.downloaded = data[6];

			theRequestManager.onResponse('trk', data, hash, trk);

			ret[hash].push(trk);
		}
	}
	return(ret);
}

/**
 * @typedef {Object} Torrent
 * @property {boolean} updated
 * @property {string} addtime - timestamp - number with quotes (e.g.: "123")
 * @property {string} base_path
 * @property {number} chkstate - rutracker_check plugin. See @ruTrackerChecker
 * @property {number} chktime
 * @property {string} comment
 * @property {string} created - timestamp - number with quotes (e.g.: "123")
 * @property {number} dl
 * @property {number} done - percentage based on 1000 (1 = 0.1%, 1000 = 100%)
 * @property {number} downloaded
 * @property {number} eta
 * @property {string} free_diskspace - number with quotes (e.g.: "123")
 * @property {string} label
 * @property {string} msg
 * @property {number} multi_file
 * @property {string} name
 * @property {number} partially_done - 1 when every selected chunk is on disk, which a fully downloaded torrent also satisfies
 * @property {string} peers (format: "0 (0)")
 * @property {string} peers_actual - number with quotes (e.g.: "123")
 * @property {number} peers_all
 * @property {string} priority - number with quotes (e.g.: "123")
 * @property {string} private - number with quotes (e.g.: "123")
 * @property {number} ratio
 * @property {number} ratioday
 * @property {string} ratiogroup
 * @property {number} ratiomonth
 * @property {number} ratioweek
 * @property {string} remaining - number with quotes (e.g.: "123")
 * @property {number} sch_ignore
 * @property {string} seedingtime - number with quotes (e.g.: "123")
 * @property {string} seeds (format "0 (0)")
 * @property {number} seeds_actual
 * @property {number} seeds_all
 * @property {string} size - number with quotes (e.g.: "123")
 * @property {string} skip_total - number with quotes (e.g.: "123")
 * @property {number} state - mask
 * @property {string} state_changed - number with quotes (e.g.: "123")
 * @property {string} status (e.g. "Seeding")
 * @property {string} throttle
 * @property {string} tracker
 * @property {string} tracker_size
 * @property {number} ul
 * @property {number} uploaded
 */


/**
 * @typedef {Object} ListResponseType
 * @property {Object.<string, Torrent>} torrents
 * @property {Object.<string, number>} labels - count of labels
 * @property {Object.<string, number>} labels_size - cumulative size of torrents by label
 */

rTorrentStub.prototype.listParseXML = function(xml)
{
	// map values as in plugins/httprpc/action.php
	// Skip datas[0] (outer array wrapper containing all rows' <value> nodes)
	const datas = xml.getElementsByTagName('data');
	const torrents = {};
	for (let d = 1, dlen = datas.length; d < dlen; d++) {
		const xmlValues = datas[d].getElementsByTagName('value');
		const vlen = xmlValues.length;
		if (vlen < 1) continue;
		const row = new Array(vlen - 1);
		let hash = '';
		for (let i = 0; i < vlen; i++) {
			let el = xmlValues[i].firstChild;
			while (el && !el.tagName)
				el = el.nextSibling || el.firstChild;
			const val = el ? ('textContent' in el ? el.textContent.trim() :
				(el.childNodes.length ? el.childNodes[0].data : '')) : '';
			if (i === 0) hash = val;
			else row[i - 1] = val;
		}
		if (hash)
			torrents[hash] = row;
	}
	const deleted = [];
	for (const hash in theRequestManager.torrents) {
		if (!(hash in torrents))
			deleted.push(hash);
	}
	return {
		t: torrents,
		// cache id (unused)
		cid: theRequestManager.cid,
		// deleted torrents
		d: deleted,
	};
}

var _HEX_LUT = new Uint8Array(128);
for (let c = 48; c <= 57; c++) _HEX_LUT[c] = 1;
for (let c = 65; c <= 70; c++) _HEX_LUT[c] = 1;
for (let c = 97; c <= 102; c++) _HEX_LUT[c] = 1;

function isHex40(str)
{
	if (typeof str !== "string" || str.length !== 40)
		return false;
	for (let i = 0; i < 40; i++) {
		const c = str.charCodeAt(i);
		if (c >= 128 || !_HEX_LUT[c])
			return false;
	}
	return true;
}

function isNonNegIntKey(key)
{
	const len = key.length;
	if (len === 0) return false;
	const c0 = key.charCodeAt(0);
	if (c0 === 48) return len === 1;
	if (c0 < 49 || c0 > 57) return false;
	for (let i = 1; i < len; i++) {
		const c = key.charCodeAt(i);
		if (c < 48 || c > 57) return false;
	}
	return true;
}

function fastDecInt(val)
{
	if (!val) return 0;
	if (typeof val === "number") return val === val ? Math.trunc(val) : 0;
	if (typeof val === "string") {
		const len = val.length;
		if (len === 1) {
			const c = val.charCodeAt(0) - 48;
			return (c >= 0 && c <= 9) ? c : 0;
		}
		const neg = val.charCodeAt(0) === 45;
		let i = neg ? 1 : 0;
		if (i < len && len <= 15) {
			let num = 0;
			for (; i < len; i++) {
				const d = val.charCodeAt(i) - 48;
				if (d < 0 || d > 9) return iv(val);
				num = num * 10 + d;
			}
			return neg ? -num : num;
		}
	}
	return iv(val);
}

/**
 * Whether a list response may key a torrent by this id. rTorrent's own ids
 * are info-hashes (40 hex characters), which is all this accepts. A
 * third-party gateway that keys torrents differently (say, one that lists
 * several rTorrent instances and has to tell the same info-hash apart in
 * each) replaces this with a check for exactly the ids it emits. Ids end up
 * in element ids and request parameters, so keep the check as narrow as the
 * ids are.
 * @param {string} id
 * @returns {boolean}
 */
rTorrentStub.prototype.isTorrentId = function(id)
{
	return isHex40(id);
}
var _defaultIsTorrentId = rTorrentStub.prototype.isTorrentId;

/**
 * @param {Object} xml
 * @returns {ListResponseType}
 */
rTorrentStub.prototype.listResponse = function(data)
{
	/** @type {ListResponseType} */
	var ret = { labels: {}, labels_size: {}, torrents: {} };
	// Admit the entire delta before changing the shared cache. PHP encodes empty
	// maps as [] and sparse row deltas as objects, so validate merged rows.
	var validMap = function(value) {
		return value !== null && typeof value === "object" &&
			(!Array.isArray(value) || value.length === 0);
	};
	var valid = validMap(data) && Number.isInteger(data.cid) &&
		validMap(data.t) && (data.full === undefined || data.full === 0 || data.full === 1);
	const checkId = (this.isTorrentId === _defaultIsTorrentId) ? isHex40 : this.isTorrentId.bind(this);
	if (valid && data.d !== undefined) {
		if (!Array.isArray(data.d)) {
			valid = false;
		} else {
			for (let i = 0, len = data.d.length; i < len; i++) {
				if (typeof data.d[i] !== "string" || !checkId(data.d[i])) {
					valid = false;
					break;
				}
			}
		}
	}
	const hasTrtHandlers = theRequestManager.trt.handlers.length > 0;
	const outTorrents = ret.torrents;
	let reqTorrents = theRequestManager.torrents;
	const fastFirstFull = valid && data.full === 1 && !Array.isArray(data.t) &&
		!(data.d && data.d.length) && Object.keys(reqTorrents).length === 0;

	if (fastFirstFull)
	{
		const dataT = data.t;
		for (const hash in dataT)
		{
			if (!Object.prototype.hasOwnProperty.call(dataT, hash))
				continue;
			const values = dataT[hash];
			if (!checkId(hash) || values === null || typeof values !== "object") {
				valid = false;
				break;
			}
			if (Array.isArray(values)) {
				for (let i = 0, vlen = values.length; i < vlen; i++) {
					const tv = typeof values[i];
					if (tv !== "string" && tv !== "number") {
						valid = false;
						break;
					}
				}
				if (!valid) break;
			} else {
				for (const key in values) {
					if (!Object.prototype.hasOwnProperty.call(values, key))
						continue;
					if (!isNonNegIntKey(key)) {
						valid = false;
						break;
					}
					const tv = typeof values[key];
					if (tv !== "string" && tv !== "number") {
						valid = false;
						break;
					}
				}
				if (!valid) break;
			}
			const name = values[4];
			const base_path = values[25];
			const msg = values[29];
			if (typeof name !== "string" || typeof base_path !== "string" || typeof msg !== "string") {
				valid = false;
				break;
			}
			let state = 0;
			const is_open = fastDecInt(values[0]);
			const is_hash_checking = fastDecInt(values[1]);
			const get_state = fastDecInt(values[3]);
			const get_hashing = fastDecInt(values[23]);
			const is_active = fastDecInt(values[28]);
			if (is_open !== 0) {
				state |= dStatus.started;
				if (get_state === 0 || is_active === 0)
					state |= dStatus.paused;
			}
			if (get_hashing !== 0)
				state |= dStatus.hashing;
			if (is_hash_checking !== 0)
				state |= dStatus.checking;
			if (msg.length && msg !== "Tracker: [Tried all trackers.]")
				state |= dStatus.error;
			const size = fastDecInt(values[5]);
			const get_completed_chunks = fastDecInt(values[6]);
			const get_hashed_chunks = fastDecInt(values[24]);
			const get_size_chunks = fastDecInt(values[7]);
			const chunks_processing = (is_hash_checking === 0) ? get_completed_chunks : get_hashed_chunks;
			const done = Math.floor(chunks_processing / get_size_chunks * 1000);
			const downloaded = fastDecInt(values[8]);
			const uploaded = fastDecInt(values[9]);
			const ratio = fastDecInt(values[10]);
			const ul = fastDecInt(values[11]);
			const dl = fastDecInt(values[12]);
			const get_chunk_size = fastDecInt(values[13]);
			const eta = (dl > 0) ? Math.floor((get_size_chunks - get_completed_chunks) * get_chunk_size / dl) : -1;
			const rawLabel = values[14];
			let label;
			if (!rawLabel) {
				label = '';
			} else if (typeof rawLabel === "string" && rawLabel.indexOf('%') === -1) {
				label = rawLabel.trim();
			} else {
				try {
					label = decodeURIComponent(rawLabel).trim();
				} catch(e) { label = ''; }
			}
			const get_peers_all = fastDecInt(values[16]) + fastDecInt(values[17]);
			const peers_actual = values[15];
			const seeds_actual = values[18];
			const pos = base_path.lastIndexOf('/');
			const save_path = (base_path.length - pos - 1 === name.length && base_path.endsWith(name)) ?
				base_path.substring(0, pos) : base_path;
			let comment = values[30];
			if (typeof comment === "string" && comment.startsWith("VRS24mrker")) {
				try {
					comment = decodeURIComponent(comment.substr(10));
				} catch(e) { comment = ''; }
			}
			const torrent = {
				msg, state, name, size, done, downloaded, uploaded, ratio, ul, dl, eta, label,
				peers_actual, peers_all: get_peers_all,
				seeds_actual, seeds_all: get_peers_all,
				remaining: values[19], priority: values[20], state_changed: values[21],
				skip_total: values[22], base_path, save_path, created: values[26],
				tracker_size: values[27], comment, free_diskspace: values[31],
				private: values[32], multi_file: fastDecInt(values[33]),
				partially_done: fastDecInt(values[34]),
				seeds: seeds_actual + " (" + get_peers_all + ")",
				peers: peers_actual + " (" + get_peers_all + ")"
			};
			if (hasTrtHandlers)
				theRequestManager.onResponse('trt', [null].concat(values), hash, torrent);
			outTorrents[hash] = torrent;
		}
		if (!valid) {
			this.invalidListResponse = true;
			this.faultString.push("Invalid list response ["+this.action+"]");
			return;
		}
		theRequestManager.cid = data.cid;
		theRequestManager.torrents = dataT;
		data = null;
		return ret;
	}

	if(valid)
	{
		const hasDeleted = data.d && data.d.length > 0;
		const deleted = hasDeleted ? new Set(data.d) : null;
		const isFull = Boolean(data.full);
		const dataT = data.t;
		for (const hash in dataT) {
			if (!Object.prototype.hasOwnProperty.call(dataT, hash))
				continue;
			const values = dataT[hash];
			if (!checkId(hash) || values === null || typeof values !== "object") {
				valid = false;
				break;
			}
			if (Array.isArray(values)) {
				const vlen = values.length;
				for (let i = 0; i < vlen; i++) {
					const v = values[i];
					const tv = typeof v;
					if (tv !== "string" && tv !== "number") {
						valid = false;
						break;
					}
				}
				if (!valid) break;
			} else {
				for (const key in values) {
					if (!Object.prototype.hasOwnProperty.call(values, key))
						continue;
					if (!isNonNegIntKey(key)) {
						valid = false;
						break;
					}
					const tv = typeof values[key];
					if (tv !== "string" && tv !== "number") {
						valid = false;
						break;
					}
				}
				if (!valid) break;
			}
			const previous = (!isFull && (!deleted || !deleted.has(hash)))
				? reqTorrents[hash]
				: null;
			const v4 = (4 in values) ? values[4] : (previous ? previous[4] : undefined);
			const v25 = (25 in values) ? values[25] : (previous ? previous[25] : undefined);
			const v29 = (29 in values) ? values[29] : (previous ? previous[29] : undefined);
			if (typeof v4 !== "string" || typeof v25 !== "string" || typeof v29 !== "string") {
				valid = false;
				break;
			}
		}
	}
	if(!valid)
	{
		this.invalidListResponse = true;
		this.faultString.push("Invalid list response ["+this.action+"]");
		return;
	}
	theRequestManager.cid = data.cid;
	const dataT = data.t;
	// A full answer lists every torrent there is, so anything held that it does
	// not mention is gone. Deletions are reported against a previous state the
	// server no longer has, and would otherwise never arrive.
	if (data.full && !Array.isArray(dataT) && !(data.d && data.d.length) && Object.keys(reqTorrents).length === 0) {
		theRequestManager.torrents = dataT;
		reqTorrents = dataT;
	} else {
		if(data.full)
			for( var hash in reqTorrents )
				if(!(hash in dataT))
					delete reqTorrents[hash];
		if(data.d)
			for (let i = 0, len = data.d.length; i < len; i++)
				delete reqTorrents[data.d[i]];
		for (const hash in dataT)
		{
			if (!Object.prototype.hasOwnProperty.call(dataT, hash))
				continue;
			const values = dataT[hash];
			const existing = reqTorrents[hash];
			if(existing !== undefined)
			{
				if (Array.isArray(values)) {
					for (let ndx = 0, len = values.length; ndx < len; ndx++)
						existing[ndx] = values[ndx];
				} else {
					for (const ndx in values)
						if (Object.prototype.hasOwnProperty.call(values, ndx))
							existing[ndx] = values[ndx];
				}
			}
			else
				reqTorrents[hash] = values;
		}
	}
	for (const hash in reqTorrents)
	{
		if (!Object.prototype.hasOwnProperty.call(reqTorrents, hash))
			continue;
		const values = reqTorrents[hash];
		var state = 0;
		var is_open = fastDecInt(values[0]);
		var is_hash_checking = fastDecInt(values[1]);
		var get_state = fastDecInt(values[3]);
		var get_hashing = fastDecInt(values[23]);
		var is_active = fastDecInt(values[28]);
		var msg = values[29];
		if(is_open!=0)
		{
			state|=dStatus.started;
			if((get_state==0) || (is_active==0))
				state|=dStatus.paused;
		}
		if(get_hashing!=0)
			state|=dStatus.hashing;
		if(is_hash_checking!=0)
			state|=dStatus.checking;
		if(msg.length && msg!="Tracker: [Tried all trackers.]")
			state|=dStatus.error;
		var name = values[4];
		var size = fastDecInt(values[5]);
		var get_completed_chunks = fastDecInt(values[6]);
		var get_hashed_chunks = fastDecInt(values[24]);
		var get_size_chunks = fastDecInt(values[7]);
		var chunks_processing = (is_hash_checking==0) ? get_completed_chunks : get_hashed_chunks;
		var done = Math.floor(chunks_processing/get_size_chunks*1000);
		var downloaded = fastDecInt(values[8]);
		var uploaded = fastDecInt(values[9]);
		var ratio = fastDecInt(values[10]);
		var ul = fastDecInt(values[11]);
		var dl = fastDecInt(values[12]);
		var get_chunk_size = fastDecInt(values[13]);
		var eta = (dl>0) ? Math.floor((get_size_chunks-get_completed_chunks)*get_chunk_size/dl) : -1;
		var rawLabel = values[14];
		var label;
		if (!rawLabel) {
			label = '';
		} else if (typeof rawLabel === "string" && rawLabel.indexOf('%') === -1) {
			label = rawLabel.trim();
		} else {
			try {
				label = decodeURIComponent(rawLabel).trim();
			} catch(e) { label = ''; }
		}

		var get_peers_not_connected = fastDecInt(values[16]);
		var get_peers_connected = fastDecInt(values[17]);
		var get_peers_all = get_peers_not_connected+get_peers_connected;
		var peers_actual = values[15];
		var seeds_actual = values[18];
		var base_path = values[25];
		var pos = base_path.lastIndexOf('/');
		var save_path = (base_path.substring(pos+1) === name) ?
			base_path.substring(0,pos) : base_path;
		var comment = values[30];
		if (typeof comment === "string" && comment.startsWith("VRS24mrker")) {
			try {
				comment = decodeURIComponent(comment.substr(10));
			} catch(e) { comment = ''; }
		}
		var torrent = {
			msg: msg,
			state: state,
			name: name,
			size: size,
			done: done,
			downloaded: downloaded,
			uploaded: uploaded,
			ratio: ratio,
			ul: ul,
			dl: dl,
			eta: eta,
			label: label,
			peers_actual: peers_actual,
			peers_all: get_peers_all,
			seeds_actual: seeds_actual,
			seeds_all: get_peers_all,
			remaining: values[19],
			priority: values[20],
			state_changed: values[21],
			skip_total: values[22],
			base_path: base_path,
			save_path: save_path,
			created: values[26],
			tracker_size: values[27],
			comment: comment,
			free_diskspace: values[31],
			private: values[32],
			multi_file: fastDecInt(values[33]),
			partially_done: fastDecInt(values[34]),
			seeds: seeds_actual + " (" + get_peers_all + ")",
			peers: peers_actual + " (" + get_peers_all + ")"
		};
		if (hasTrtHandlers)
			theRequestManager.onResponse('trt', [null].concat(values), hash, torrent);
		outTorrents[hash] = torrent;
	}
	data = null; // clean up memory leak
	return( ret );
}

rTorrentStub.prototype.isError = function()
{
	return(this.faultString.length);
}

rTorrentStub.prototype.logErrorMessages = function()
{
	for(var i in this.faultString)
		noty(this.faultString[i],"error");
}

if (typeof $ !== "undefined" && typeof $.ajaxTransport === "function")
{
	// Use native XHR responseType="json" for async JSON requests (avoiding copying
	// multi-megabyte responses to UTF-16 strings before JSON.parse()) and raw text
	// for async XMLRPC list responses (avoiding building 350k+ XML DOM nodes).
	// Registered on "+*" so tests loaded afterward calling "+*"/"+json"/"+xml" still win.
	$.ajaxTransport("+*", function(options)
	{
		const isFastJson = options.dataType === "json";
		const isFastXmlList = options.dataType === "xml" && options._fastXmlList;
		if ((!isFastJson && !isFastXmlList) || !options.async || typeof XMLHttpRequest === "undefined" || options.crossDomain ||
			(options.xhr && $.ajaxSettings && options.xhr !== $.ajaxSettings.xhr))
			return;
		let xhr;
		return {
			send: function(headers, complete)
			{
				xhr = options.xhr ? options.xhr() : new XMLHttpRequest();
				if (!xhr || (isFastJson && !("responseType" in xhr))) {
					complete(0, "error");
					return;
				}
				xhr.open(options.type, options.url, true, options.username, options.password);
				if (isFastJson)
					xhr.responseType = "json";
				for (const h in headers)
					if (headers[h] !== undefined)
						xhr.setRequestHeader(h, headers[h]);
				xhr.onload = function()
				{
					const status = xhr.status;
					const statusText = xhr.statusText;
					const hdrs = xhr.getAllResponseHeaders();
					if (status === 204) {
						complete(204, "nocontent", { text: "" }, hdrs);
					} else if (isFastXmlList) {
						complete(status, statusText || (status >= 200 && status < 300 ? "OK" : "error"), { xml: xhr.responseText }, hdrs);
					} else if (status >= 200 && status < 300 || status === 304) {
						complete(status, statusText || "OK", { json: xhr.response }, hdrs);
					} else {
						complete(status, statusText || "error", { json: xhr.response }, hdrs);
					}
				};
				xhr.onerror = function() { complete(0, "error"); };
				xhr.ontimeout = function() { complete(0, "timeout"); };
				xhr.onabort = function() { complete(0, "abort"); };
				xhr.send(options.hasContent && options.data || null);
			},
			abort: function()
			{
				if (xhr) {
					xhr.onload = xhr.onerror = xhr.ontimeout = xhr.onabort = null;
					xhr.abort();
				}
			}
		};
	});
}

function Ajax(URI, isASync, onComplete, onTimeout, onError, reqTimeout, partialData)
{
	var stub = URI instanceof rTorrentStub ? URI : new rTorrentStub(URI);
	// A failed request and a rejected list reach the error callback with the
	// same arguments, including the daemon state named by X-rTorrent-State.
	var reportError = function(jqXHR, status, textStatus, response)
	{
		onError(status+" ["+textStatus+","+stub.action+"]", response,
			rTorrentStateHeader(jqXHR));
	};
	var request = $.ajax(
	{
		type: stub.method,
		url: stub.mountPoint,
		async: (isASync == null) ? true : isASync,
		contentType: stub.contentType,
		data: (stub.content == null) ? "" : stub.content,
		processData: false,
		timeout: reqTimeout || 10000,
		cache: stub.cache,
		ifModified: stub.ifModified,
		dataType: stub.dataType,
		_fastXmlList: (stub.action === "list" && stub.dataType === "xml"),
		traditional: true,
		global: true
	});

	request.fail(function(jqXHR, textStatus, errorThrown)
	{
		Ajax_UpdateTime(jqXHR);

		if((jqXHR.status == 401) && !stub.handleUnauthorizedAsError)
			// Auth normally navigates globally. A request owning a terminal lock can
			// opt into its scoped error callback so it can diagnose and release.
		{
			if(!theWebUI.authExpired)
			{
				theWebUI.authExpired = true;
				window.location.reload();	// navigation -> auth layer redirects to login
			}
			stub = null;
			return;
		}
		// A local timeout or status-zero transport failure cannot prove whether a
		// settings write (or its restore) completed remotely. A scoped callback
		// keeps that Save locked instead of treating the client timer as a barrier.
		if(((jqXHR.status == 0) || (textStatus=="timeout")) && stub.finishIndeterminateFailure())
		{
			stub = null;
			return;
		}
		if(stub.dropTrackerStatusCommands(jqXHR.responseText))
		{
			Ajax(stub.URI, isASync, onComplete, onTimeout, onError, reqTimeout);
			stub = null;
			return;
		}
		if((textStatus=="timeout") && ($type(onTimeout) == "function"))
			onTimeout();
		else if($type(onError) == "function")
		{
			var status = "Status unavailable";
			var response = "Response unavailable";
			try { status = jqXHR.status; response = jqXHR.responseText; } catch(e) {};
			if( stub.dataType=="script" )
				response = errorThrown;
			else
				response = getXMLRPCFaultString(response);
			reportError(jqXHR, status, textStatus, response);
		}
		stub.finishSetsettingsFailure();
		stub = null; // Cleanup memory leak
	});

	request.done(function(data, textStatus, jqXHR)
	{
		Ajax_UpdateTime(jqXHR);

		var responseText = stub.getResponse(data);
		if(stub.isError() && stub.dropTrackerStatusCommands(stub.faultString.join("\n")))
		{
			Ajax(stub.URI, isASync, onComplete, onTimeout, onError, reqTimeout);
			stub = null;
			return;
		}
		// The error callback reports a rejected list; a second notice would repeat it.
		var rejectedList = stub.invalidListResponse && ($type(onError)=="function");
		if(!rejectedList)
			stub.logErrorMessages();
		if(!stub.isError()) {
			if (partialData) {
				if (responseText instanceof Object && !(responseText instanceof XMLDocument)) {
					// merge responses for this.hashes with previous partialData
					Object.assign(responseText, partialData);
				} else if (responseText instanceof String) {
					// keep responseText = this.allHashes[0]
					responseText = partialData;
				}
			}
			// If the ajax call is pending
			if (stub.commandOffset < stub.commands.length) {
				stub.makeNextMultiCall();
				Ajax(stub, isASync, onComplete, onTimeout, onError, reqTimeout, responseText);
			} else {
				if(stub.listRequired) {
					Ajax("?list=1", isASync, onComplete, onTimeout, onError, reqTimeout);
				} else {
					switch($type(onComplete)) {
						case "function": {
							onComplete(responseText);
							break;
						}
						case "array": {
							onComplete[0].apply(onComplete[1], new Array(responseText, onComplete[2]));
							break;
						}
					}
				}
			}
			responseText = null; // Cleanup memory leak
		}
		else
		{
			if(rejectedList)
				reportError(jqXHR, jqXHR.status, "parsererror", "Invalid list response");
			if(stub.xmlRPCFault)
				stub.finishSetsettingsFailure();
			stub.finishXMLFailure();
		}
		stub = null; // Cleanup memory leak
	});

	// Nullify ajax request varriables to cleanup up memory leaks
	request.onreadystatechange = null;
	request = null;
}

function Ajax_UpdateTime(jqXHR)
{
	// X-Server-Timestamp is emitted by CachedEcho::send for this purpose and is
	// produced when the response is, including on the conditional-GET path.
	// Date can arrive from any intermediary, so a cached or revalidated
	// response carries the age of the cache into every duration on the page.
	var timestamp = jqXHR.getResponseHeader("X-Server-Timestamp");
	var serverDelta = (timestamp != null) ? new Date().getTime()-iv(timestamp)*1000 : null;

	if(theWebUI.serverDeltaTime==0 && serverDelta!==null)
		theWebUI.serverDeltaTime = serverDelta;

	if(theWebUI.deltaTime==0)
	{
		if(serverDelta!==null)
			theWebUI.deltaTime = serverDelta;
		else
		{
			var diff = 0;
			try { diff = new Date().getTime()-Date.parse(jqXHR.getResponseHeader("Date")); } catch(e) { diff = 0; };
			theWebUI.deltaTime = iv(diff);
			diff = null; // Cleanup memory leak
		}
	}
	timestamp = null; // Cleanup memory leak
	jqXHR = null; // Cleanup memory leak
}

// Recalculate time deltas after browser sleep/tab suspension
document.addEventListener("visibilitychange", function()
{
	if(!document.hidden)
	{
		theWebUI.deltaTime = 0;
		theWebUI.serverDeltaTime = 0;
	}
});

$(document).ready(function()
{
	var timer = null;

	$(document).ajaxStart( function()
	{
		timer = window.setTimeout( function()
		{
			$('#ind').css( { visibility: 'visible' } )
		}, 500);
	});
	$(document).ajaxStop( function()
	{
	        if(timer)
        	{
        		window.clearTimeout(timer);
	        	timer = null;
		}
		$('#ind').css( { visibility: "hidden" } );
	});
});
