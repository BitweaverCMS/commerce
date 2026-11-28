/* Revenue matrix: per-row cumulative revenue chart with x aligned to the table columns. */
(function () {
	"use strict";

	var COLORS = [ "#2e7d32", "#8a949c", "#c9cfd4" ];
	var data, table;

	function money( v ) {
		var n = v >= 1e6 ? ( v / 1e6 ).toFixed( 2 ) + "M" : v >= 1e3 ? Math.round( v / 1e3 ) + "k" : String( Math.round( v ) );
		return ( data.symbol_left || "" ) + n + ( data.symbol_right || "" );
	}

	function esc( s ) {
		return String( s ).replace( /[&<>"]/g, function ( c ) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; } );
	}

	// cumulative points, split into solid (actual) and dashed (projected, starting at the last actual point)
	function cumulative( rowKey ) {
		var row = data.rows[rowKey], s = 0, solid = [], dash = [];
		if( !row ) { return null; }
		row.points.forEach( function ( p, i ) {
			if( !p ) { return; }
			s += p[0];
			if( p[1] === "a" ) {
				solid.push( [ i, s ] );
			} else {
				if( !dash.length && solid.length ) { dash.push( solid[solid.length - 1] ); }
				dash.push( [ i, s ] );
			}
		} );
		return { label: row.label, solid: solid, dash: dash, total: s };
	}

	function draw( tr ) {
		var td = tr.cells[1], svg = td.querySelector( "svg" ), legend = td.querySelector( ".revenue-legend" );
		var ths = table.tHead.rows[0].cells, rowKey = tr.getAttribute( "data-row" );
		var W = td.clientWidth, H = 150, top = 10, bot = 20, xs = [], i;
		for( i = 1; i < ths.length; i++ ) {
			xs.push( ths[i].offsetLeft - td.offsetLeft + ths[i].offsetWidth / 2 );
		}
		var keys = [ rowKey ], series = [];
		while( keys.length < 3 && data.rows[keys[keys.length - 1]] ) { keys.push( data.rows[keys[keys.length - 1]].prior ); }
		keys.forEach( function ( k, n ) {
			var c = cumulative( k );
			if( c && c.total ) { c.color = COLORS[n]; c.width = n ? 1.5 : 2.5; series.push( c ); }
		} );

		var max = 1;
		series.forEach( function ( sr ) { sr.solid.concat( sr.dash ).forEach( function ( p ) { max = Math.max( max, p[1] ); } ); } );
		var raw = max / 3, mag = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
		var step = [ 1, 2, 2.5, 5, 10 ].map( function ( f ) { return f * mag; } ).filter( function ( v ) { return v >= raw; } )[0];
		var topV = step * Math.ceil( max / step );
		var y = function ( v ) { return top + ( H - top - bot ) * ( 1 - v / topV ); };
		var path = function ( pts, sr, dashed ) {
			if( !pts.length ) { return ""; }
			var d = pts.map( function ( p, j ) { return ( j ? "L" : "M" ) + xs[p[0]].toFixed( 1 ) + " " + y( p[1] ).toFixed( 1 ); } ).join( "" );
			return '<path d="' + d + '" fill="none" stroke="' + sr.color + '" stroke-width="' + sr.width + '"' + ( dashed ? ' stroke-dasharray="5 4"' : "" ) + ' stroke-linejoin="round"/>';
		};

		var g = "", v;
		for( v = step; v <= topV + 1; v += step ) {
			g += '<line class="revenue-grid" x1="0" x2="' + W + '" y1="' + y( v ) + '" y2="' + y( v ) + '"/><text x="4" y="' + ( y( v ) - 3 ) + '">' + esc( money( v ) ) + "</text>";
		}
		g += '<line class="revenue-grid" x1="0" x2="' + W + '" y1="' + y( 0 ) + '" y2="' + y( 0 ) + '"/>';
		if( rowKey === data.today.row && data.today.col !== false && xs[data.today.col] !== undefined ) {
			var tx = xs[data.today.col];
			g += '<line class="revenue-today" x1="' + tx + '" x2="' + tx + '" y1="' + top + '" y2="' + ( H - bot ) + '"/><text x="' + tx + '" y="' + ( H - 6 ) + '" text-anchor="middle">today</text>';
		}
		series.slice().reverse().forEach( function ( sr ) {
			g += path( sr.solid, sr, false ) + path( sr.dash, sr, true );
			if( sr === series[0] && sr.solid.length && sr.dash.length ) {
				var last = sr.solid[sr.solid.length - 1];
				g += '<circle cx="' + xs[last[0]] + '" cy="' + y( last[1] ) + '" r="3.5" fill="' + sr.color + '"/>';
			}
		} );
		svg.setAttribute( "width", W );
		svg.setAttribute( "height", H );
		svg.setAttribute( "viewBox", "0 0 " + W + " " + H );
		svg.innerHTML = g;

		legend.innerHTML = series.map( function ( sr ) {
			return '<span><i style="border-color:' + sr.color + ( sr.dash.length && !sr.solid.length ? ";border-top-style:dashed" : "" ) + '"></i>' +
				esc( sr.label ) + ( sr.dash.length ? " (projected)" : "" ) + "<b>" + esc( money( sr.total ) ) + "</b></span>";
		} ).join( "" );
	}

	function drawOpen() {
		Array.prototype.forEach.call( table.querySelectorAll( "tr.revenue-chart" ), function ( tr ) {
			if( !tr.hidden ) { draw( tr ); }
		} );
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( ".revenue-matrix-controls select[data-autosubmit]" ), function ( sel ) {
			sel.addEventListener( "change", function () { sel.form.submit(); } );
		} );
		var wrap = document.getElementById( "revenue-matrix" ), dataEl = document.getElementById( "revenue-chart-data" );
		if( !wrap || !dataEl ) { return; }
		data = JSON.parse( dataEl.textContent );
		table = wrap.querySelector( "table" );

		wrap.addEventListener( "click", function ( e ) {
			var btn = e.target.closest( ".revenue-chart-btn" );
			if( !btn ) { return; }
			var rowKey = btn.getAttribute( "data-row" ), target = null;
			Array.prototype.forEach.call( table.querySelectorAll( "tr.revenue-chart" ), function ( tr ) {
				if( tr.getAttribute( "data-row" ) === rowKey ) { target = tr; }
			} );
			var opening = target && target.hidden;
			Array.prototype.forEach.call( table.querySelectorAll( "tr.revenue-chart" ), function ( tr ) { tr.hidden = true; } );
			Array.prototype.forEach.call( table.querySelectorAll( ".revenue-chart-btn" ), function ( b ) { b.setAttribute( "aria-expanded", "false" ); } );
			if( opening ) {
				target.hidden = false;
				btn.setAttribute( "aria-expanded", "true" );
				draw( target );
			}
		} );

		var timer;
		window.addEventListener( "resize", function () { clearTimeout( timer ); timer = setTimeout( drawOpen, 150 ); } );
		drawOpen();

		// open the matrix scrolled to the current period
		var now = table.querySelector( ".revenue-partial" );
		if( now ) { wrap.scrollLeft = Math.max( 0, now.offsetLeft - wrap.clientWidth / 2 ); }
	}

	if( document.readyState === "loading" ) {
		document.addEventListener( "DOMContentLoaded", init );
	} else {
		init();
	}
})();
