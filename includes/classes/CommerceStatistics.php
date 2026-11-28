<?php
//
// +----------------------------------------------------------------------+
// | bitcommerce                                                          |
// +----------------------------------------------------------------------+
// | Copyright (c) 2007 bitcommerce.org                                   |
// |                                                                      |
// | http://www.bitcommerce.org                                           |
// +----------------------------------------------------------------------+
// | This source file is subject to version 2.0 of the GPL license        |
// +----------------------------------------------------------------------+
/* vim: :set fdm=marker : */

require_once( KERNEL_PKG_CLASS_PATH.'BitSingleton.php' );

class CommerceStatistics extends BitSingleton {

    public function __wakeup() {
		parent::__wakeup();
	}

	public function __sleep() {
		return parent::__sleep();
	}

// {{{ =================== Customers ====================

	function getAbandonedCustomers( &$pParamHash ) {
		return $this->getCustomerActivity( $pParamHash, FALSE );
	}
	function getRetainedCustomers( &$pParamHash ) {
		return $this->getCustomerActivity( $pParamHash );
	}

	function getCustomerActivity( &$pParamHash, $pRetained=TRUE ) {
		$sortMode = '';
		if( !empty( $pParamHash['sort_mode'] ) ) {
			switch( $pParamHash['sort_mode'] ) {
				case 'orders_asc':
					$sortMode = 'COUNT(`orders_id`) ASC, ';
					break;
				case 'orders_desc':
					$sortMode = 'COUNT(`orders_id`) DESC, ';
					break;
				case 'first_purchase_asc':
					$sortMode = 'MIN(co.`date_purchased`) ASC, ';
					break;
				case 'first_purchase_desc':
					$sortMode = 'MIN(co.`date_purchased`) DESC, ';
					break;
				case 'age_asc':
					$sortMode = 'MAX(co.`date_purchased`) - MIN(co.`date_purchased`) ASC, ';
					break;
				case 'age_desc':
					$sortMode = 'MAX(co.`date_purchased`) - MIN(co.`date_purchased`) DESC, ';
					break;
				case 'last_purchase_asc':
					$sortMode = 'MAX(co.`date_purchased`) ASC, ';
					break;
				case 'last_purchase_desc':
					$sortMode = 'MAX(co.`date_purchased`) DESC, ';
					break;
				case 'revenue_asc':
					$sortMode = 'SUM(co.`order_total`) DESC, ';
					break;
			}
		} else {
			$pParamHash['sort_mode'] = 'revenue_desc';
		}


		$interval = BitBase::getParameter( $pParamHash, 'interval', '2 years' );

		$bindVars[] = $interval;
		$bindVars[] = $interval;
		$bindVars[] = $interval;

		$comparison = $pRetained ? '<' : '>';

		$sortMode .= 'SUM(co.`order_total`) DESC';

		BitBase::prepGetList( $pParamHash );

		$sql = "SELECT uu.`user_id`,uu.`real_name`, uu.`login`,SUM(order_total) AS `revenue`, COUNT(orders_id) AS `orders`, MIN(`date_purchased`) AS `first_purchase`, MIN(`orders_id`) AS `first_orders_id`, MAX(date_purchased) AS `last_purchase`, MAX(`orders_id`) AS `last_orders_id`, MAX(date_purchased) - MIN(date_purchased) AS `age`
				FROM com_orders co 
					INNER JOIN users_users uu ON(co.customers_id=uu.user_id) 
				WHERE NOW() - " . $this->mDb->SqlIntToTimestamp( 'uu.registration_date' ) . " > ? 
				GROUP BY  uu.`user_id`,uu.`real_name`, uu.`login`
				HAVING NOW() - MIN(co.date_purchased) > ? AND NOW() - MAX(co.date_purchased) ".$comparison." ? ORDER BY $sortMode";
		if( $rs = $this->mDb->query( $sql, $bindVars ) ) {
			while( $row = $rs->fetchRow() ) {
				$ret['customers'][$row['user_id']] = $row;
				@$ret['totals']['orders'] += $row['orders'];
				@$ret['totals']['revenue'] += $row['revenue'];
				@$ret['totals']['customers']++;
			}
		}
		return $ret;
	}

// }}}

// {{{ =================== Revenue ====================
	private function reportDate( $period, $column ) {
		return $this->mDb->SQLDate( zen_report_period( $period ), $column );
	}

	function getAggregateRevenue( $pParamHash ) {

		$bindVars = array();
		$whereSql = '';

		if( empty( $pParamHash['period'] ) ) {
			$pParamHash['period'] = 'Y-m';
		}
		if( empty( $pParamHash['max_records'] ) ) {
			$pParamHash['max_records'] = 12;
		}

		if( isset( $pParamHash['order_min'] ) ) {
			$whereSql .= ' AND co.`order_total`>? ';
			$bindVars[] = $pParamHash['order_min'];
		}
		
		if( !empty( $pParamHash['delivery_country'] ) ) {
			$whereSql .= ' AND co.`delivery_country`=? ';
			$bindVars[] = $pParamHash['delivery_country'];
		}
		
		$ret = array();

		$sql = "SELECT ".$this->reportDate( $pParamHash['period'], '`date_purchased`' )." AS `hash_key`, ROUND( SUM( `order_total` ), 2 )  AS `gross_revenue`, COUNT( `orders_id` ) AS `order_count`, ROUND( SUM( `order_total` ) / COUNT( `orders_id` ), 2) AS `avg_order_size`
				FROM " . TABLE_ORDERS . " co WHERE co.`orders_status_id` > 0 $whereSql
				GROUP BY `hash_key` 
				ORDER BY `hash_key` DESC";
		if( $rs = $this->mDb->query( $sql, $bindVars, $pParamHash['max_records'] ) ) {
			if( $rs->RowCount() ) {
				$ret['stats']['gross_revenue_max'] = 0;
				$ret['stats']['order_count_max'] = 0;
				while( $row = $rs->fetchRow() ) {
					$ret[$row['hash_key']] = $row;
					if( $ret['stats']['order_count_max'] < $row['order_count'] ) {
						$ret['stats']['order_count_max'] = $row['order_count'];
					}
					if( $ret['stats']['gross_revenue_max'] < $row['gross_revenue'] ) {
						$ret['stats']['gross_revenue_max'] = $row['gross_revenue'];
					}
				}
			}
		}

		return( $ret );
	}

	// {{{ --- Revenue matrix ---

	/**
	 * Grid layout for a report period. Every getAggregateRevenue() key "<row>-<col>" is one matrix cell:
	 * daily rows are months with day columns; every other period has one row per year.
	 */
	public static function getMatrixLayout( $pPeriod ) {
		$period = zen_report_period( $pPeriod );
		switch( $period ) {
			case 'Y-m-d':
				$ret = array( 'cols' => self::padRange( 1, 31 ), 'unit' => 'days', 'unit_one' => 'day', 'windows' => array( 7, 14, 28, 56 ), 'default_window' => 28 );
				break;
			case 'Y-\WeekW':
				$ret = array( 'cols' => array(), 'unit' => 'weeks', 'unit_one' => 'week', 'windows' => array( 4, 8, 13, 26 ), 'default_window' => 8 );
				foreach( self::padRange( 1, 53 ) as $week ) {
					$ret['cols'][] = 'Week'.$week;
				}
				break;
			case 'Y-\QQ':
				$ret = array( 'cols' => array( 'Q1', 'Q2', 'Q3', 'Q4' ), 'unit' => 'quarters', 'unit_one' => 'quarter', 'windows' => array( 1, 2 ), 'default_window' => 1 );
				break;
			case 'Y-':
				// the yearly forecast is computed from months
				$ret = array( 'cols' => array( '' ), 'unit' => 'months', 'unit_one' => 'month', 'windows' => array( 1, 2, 3, 6 ), 'default_window' => 2 );
				break;
			case 'Y-m':
			default:
				$ret = array( 'cols' => self::padRange( 1, 12 ), 'unit' => 'months', 'unit_one' => 'month', 'windows' => array( 1, 2, 3, 6 ), 'default_window' => 2 );
				break;
		}
		$ret['period'] = $period;
		$ret['chart'] = count( $ret['cols'] ) > 1;
		return $ret;
	}

	private static function padRange( $pFrom, $pTo ) {
		$ret = array();
		for( $i = $pFrom; $i <= $pTo; $i++ ) {
			$ret[] = str_pad( $i, 2, '0', STR_PAD_LEFT );
		}
		return $ret;
	}

	/**
	 * Row and column of the period holding $pTime. Weeks follow the SQL report key (Postgres WW: 7-day blocks
	 * counted from 1 January), not ISO weeks, so a week column covers the same calendar days every year.
	 */
	public static function getMatrixCell( $pPeriod, $pTime ) {
		$year = date( 'Y', $pTime );
		switch( $pPeriod ) {
			case 'Y-m-d':
				return array( date( 'Y-m', $pTime ), date( 'd', $pTime ) );
			case 'Y-\WeekW':
				return array( $year, 'Week'.str_pad( floor( date( 'z', $pTime ) / 7 ) + 1, 2, '0', STR_PAD_LEFT ) );
			case 'Y-\QQ':
				return array( $year, 'Q'.ceil( date( 'n', $pTime ) / 3 ) );
			case 'Y-':
				return array( $year, '' );
			default:
				return array( $year, date( 'm', $pTime ) );
		}
	}

	public static function getMatrixPriorRow( $pPeriod, $pRow ) {
		return $pPeriod == 'Y-m-d' ? ( substr( $pRow, 0, 4 ) - 1 ).substr( $pRow, 4 ) : (string)( $pRow - 1 );
	}

	/**
	 * Ordered periods of one calendar year, found by walking its days, so short periods (Week53, February) and
	 * leap days come out the same way the SQL grouping does.
	 */
	private static function getMatrixPeriods( $pPeriod, $pYear ) {
		$ret = array();
		for( $day = 0; date( 'Y', $time = mktime( 12, 0, 0, 1, 1 + $day, $pYear ) ) == $pYear; $day++ ) {
			list( $row, $col ) = self::getMatrixCell( $pPeriod, $time );
			$key = $row.'-'.$col;
			if( empty( $ret[$key] ) ) {
				$ret[$key] = array( 'year' => (int)$pYear, 'row' => $row, 'col' => $col, 'key' => $key, 'days' => 0 );
			}
			$ret[$key]['days']++;
		}
		return $ret;
	}

	/**
	 * Seasonal-naive forecast scaled by trailing year-over-year growth.
	 * Each remaining period of this year = last year's same period x the growth over the last $pWindow complete
	 * periods (revenue and orders separately). Next year = this year (actual where complete, projected otherwise)
	 * x (1 + next-year growth), which defaults to this year's projected total over last year's total.
	 */
	public static function getRevenueForecast( $pPeriod, $pStats, $pWindow, $pNextGrowth, $pNow ) {
		$year = (int)date( 'Y', $pNow );
		$periods = array_values( array_merge( self::getMatrixPeriods( $pPeriod, $year - 1 ), self::getMatrixPeriods( $pPeriod, $year ) ) );
		list( $curRow, $curCol ) = self::getMatrixCell( $pPeriod, $pNow );
		$curKey = $curRow.'-'.$curCol;

		$cur = count( $periods );
		$maxDays = 0;
		foreach( $periods as $i => $p ) {
			$maxDays = max( $maxDays, $p['days'] );
			if( $p['key'] == $curKey ) {
				$cur = $i;
			}
		}
		$rev = function( $pKey ) use ( $pStats ) {
			return empty( $pStats[$pKey]['gross_revenue'] ) ? 0 : (float)$pStats[$pKey]['gross_revenue'];
		};
		$orders = function( $pKey ) use ( $pStats ) {
			return empty( $pStats[$pKey]['order_count'] ) ? 0 : (int)$pStats[$pKey]['order_count'];
		};
		$priorKey = function( $pPeriodHash ) use ( $pPeriod ) {
			return self::getMatrixPriorRow( $pPeriod, $pPeriodHash['row'] ).'-'.$pPeriodHash['col'];
		};

		// trailing window: complete periods only, skipping stubs such as Week53
		$trail = array( 'rev' => 0, 'prior_rev' => 0, 'orders' => 0, 'prior_orders' => 0 );
		$used = 0;
		for( $i = $cur - 1; $i >= 0 && $used < $pWindow; $i-- ) {
			$p = $periods[$i];
			$pk = $priorKey( $p );
			if( $p['days'] < $maxDays / 2 || !$rev( $p['key'] ) || !$rev( $pk ) ) {
				continue;
			}
			$trail['rev'] += $rev( $p['key'] );
			$trail['prior_rev'] += $rev( $pk );
			$trail['orders'] += $orders( $p['key'] );
			$trail['prior_orders'] += $orders( $pk );
			$used++;
		}

		$ytd = 0;
		$ytdMatched = 0;
		$ytdPrior = 0;
		for( $i = 0; $i < $cur; $i++ ) {
			$p = $periods[$i];
			if( $p['year'] == $year ) {
				$ytd += $rev( $p['key'] );
				if( $rev( $p['key'] ) && $rev( $priorKey( $p ) ) ) {
					$ytdMatched += $rev( $p['key'] );
					$ytdPrior += $rev( $priorKey( $p ) );
				}
			}
		}

		$ret = array(
			'cur_row' => $curRow,
			'cur_col' => $curCol,
			'cur_key' => $curKey,
			'window_used' => $used,
			'growth' => $trail['prior_rev'] ? $trail['rev'] / $trail['prior_rev'] : 1,
			'order_growth' => $trail['prior_orders'] ? $trail['orders'] / $trail['prior_orders'] : 1,
			'ytd_growth' => $ytdPrior ? $ytdMatched / $ytdPrior : NULL, // NULL until a complete period this year has a prior-year match
			'ytd' => $ytd,
			'last_year' => 0,
			'projected' => array(),
			'this_year' => array(),
			'next' => array(),
		);

		$full = $ytd;
		$fullYtd = $ytd;
		foreach( $periods as $i => $p ) {
			if( $p['year'] < $year ) {
				$ret['last_year'] += $rev( $p['key'] );
			} elseif( $i < $cur ) {
				$ret['this_year'][$p['key']] = array( 'rev' => $rev( $p['key'] ), 'orders' => $orders( $p['key'] ) );
			} elseif( $priorRev = $rev( $priorKey( $p ) ) ) {
				$ret['projected'][$p['key']] = array( 'rev' => $priorRev * $ret['growth'], 'orders' => max( 1, round( $orders( $priorKey( $p ) ) * $ret['order_growth'] ) ), 'yoy' => $ret['growth'] );
				$ret['this_year'][$p['key']] = $ret['projected'][$p['key']];
				$full += $priorRev * $ret['growth'];
				$fullYtd += $priorRev * ( is_null( $ret['ytd_growth'] ) ? $ret['growth'] : $ret['ytd_growth'] );
			}
		}
		$ret['full'] = $full;
		$ret['low'] = min( $full, $fullYtd );
		$ret['high'] = max( $full, $fullYtd );
		$ret['default_next_growth'] = $ret['last_year'] ? $full / $ret['last_year'] - 1 : 0;
		$ret['next_growth'] = is_null( $pNextGrowth ) ? $ret['default_next_growth'] : $pNextGrowth;

		$nextFactor = 1 + $ret['next_growth'];
		foreach( self::getMatrixPeriods( $pPeriod, $year + 1 ) as $p ) {
			$base = BitBase::getParameter( $ret['this_year'], $priorKey( $p ) );
			if( !empty( $base['rev'] ) ) {
				$ret['next'][$p['key']] = array( 'rev' => $base['rev'] * $nextFactor, 'orders' => max( 1, round( $base['orders'] * $nextFactor ) ), 'yoy' => $nextFactor );
			}
		}
		return $ret;
	}

	/**
	 * Revenue matrix with year-over-year growth, this year's projection and next year's projection, laid out for
	 * admin_revenue_matrix.tpl. Parameters: period, projected (0 hides projections), growth_window, next_growth (%).
	 */
	public function getRevenueMatrix( $pParamHash ) {
		$layout = self::getMatrixLayout( BitBase::getParameter( $pParamHash, 'period' ) );
		$period = $layout['period'];
		$now = BitBase::getParameter( $pParamHash, 'now', time() );
		$year = (int)date( 'Y', $now );
		$showProjected = (bool)BitBase::getParameter( $pParamHash, 'projected', TRUE );
		$window = (int)BitBase::getParameter( $pParamHash, 'growth_window', $layout['default_window'] );
		if( !in_array( $window, $layout['windows'] ) ) {
			$window = $layout['default_window'];
		}
		$nextGrowth = NULL;
		$nextGrowthParam = BitBase::getParameter( $pParamHash, 'next_growth' );
		if( is_numeric( $nextGrowthParam ) ) {
			$nextGrowth = max( -0.9, min( 10, $nextGrowthParam / 100 ) );
		}

		$stats = $this->getAggregateRevenue( array( 'period' => $period, 'max_records' => -1, 'order_min' => .01 ) );
		unset( $stats['stats'] );

		if( $period == 'Y-' ) {
			$monthly = $this->getAggregateRevenue( array( 'period' => 'Y-m', 'max_records' => -1, 'order_min' => .01 ) );
			unset( $monthly['stats'] );
			$forecast = self::getRevenueForecast( 'Y-m', $monthly, $window, $nextGrowth, $now );
			$sum = function( $pHash ) {
				$ret = array( 'rev' => 0, 'orders' => 0 );
				foreach( $pHash as $value ) {
					$ret['rev'] += $value['rev'];
					$ret['orders'] += $value['orders'];
				}
				return $ret;
			};
			$forecast['projected'] = array( $year.'-' => $sum( $forecast['this_year'] ) + array( 'yoy' => $forecast['last_year'] ? $forecast['full'] / $forecast['last_year'] : NULL ) );
			$forecast['next'] = $forecast['next'] ? array( ( $year + 1 ).'-' => $sum( $forecast['next'] ) + array( 'yoy' => 1 + $forecast['next_growth'] ) ) : array();
			$forecast['cur_row'] = (string)$year;
			$forecast['cur_col'] = '';
			$forecast['cur_key'] = $year.'-';
		} else {
			$forecast = self::getRevenueForecast( $period, $stats, $window, $nextGrowth, $now );
		}

		// value shown in a cell, or NULL
		$cellValue = function( $pRow, $pCol ) use ( $stats, $forecast, $showProjected ) {
			$key = $pRow.'-'.$pCol;
			$actual = empty( $stats[$key] ) ? NULL : array( 'rev' => (float)$stats[$key]['gross_revenue'], 'orders' => (int)$stats[$key]['order_count'], 'kind' => 'actual', 'key' => $key );
			if( $key == $forecast['cur_key'] ) {
				if( $showProjected && !empty( $forecast['projected'][$key] ) ) {
					return $forecast['projected'][$key] + array( 'kind' => 'partial', 'sofar' => $actual ? $actual['rev'] : 0 );
				}
				return $actual ? array_merge( $actual, array( 'kind' => 'partial-actual' ) ) : NULL;
			}
			if( $actual ) {
				return $actual;
			}
			if( $showProjected ) {
				if( !empty( $forecast['projected'][$key] ) ) {
					return $forecast['projected'][$key] + array( 'kind' => 'projected' );
				} elseif( !empty( $forecast['next'][$key] ) ) {
					return $forecast['next'][$key] + array( 'kind' => 'projected' );
				}
			}
			return NULL;
		};
		$rowTotal = function( $pRow ) use ( $layout, $cellValue ) {
			$ret = 0;
			foreach( $layout['cols'] as $col ) {
				if( $value = $cellValue( $pRow, $col ) ) {
					$ret += $value['rev'];
				}
			}
			return $ret;
		};
		$rowLabel = function( $pRow ) use ( $period ) {
			return $period == 'Y-m-d' ? date( 'M Y', mktime( 12, 0, 0, (int)substr( $pRow, 5, 2 ), 1, (int)substr( $pRow, 0, 4 ) ) ) : $pRow;
		};

		// rows, newest first
		$rowKeys = array();
		if( $period == 'Y-m-d' ) {
			$month = (int)date( 'n', $now );
			for( $offset = $showProjected ? 24 - $month : 0; $offset >= -13; $offset-- ) {
				$rowKeys[] = date( 'Y-m', mktime( 12, 0, 0, $month + $offset, 1, $year ) );
			}
		} else {
			$firstYear = $year;
			foreach( array_keys( $stats ) as $key ) {
				$firstYear = min( $firstYear, (int)substr( $key, 0, 4 ) );
			}
			for( $y = $showProjected ? $year + 1 : $year; $y >= $firstYear; $y-- ) {
				$rowKeys[] = (string)$y;
			}
		}

		$values = array();
		$max = array( 'rev' => 0, 'orders' => 0 );
		foreach( $rowKeys as $row ) {
			foreach( $layout['cols'] as $col ) {
				if( $values[$row][$col] = $cellValue( $row, $col ) ) {
					$max['rev'] = max( $max['rev'], $values[$row][$col]['rev'] );
					$max['orders'] = max( $max['orders'], $values[$row][$col]['orders'] );
				}
			}
		}

		$baseQuery = array( 'display' => 'matrix', 'period' => $period, 'growth_window' => $window );
		if( !is_null( $nextGrowth ) ) {
			$baseQuery['next_growth'] = round( $nextGrowth * 100, 1 );
		}
		$url = BITCOMMERCE_PKG_URL.'admin/revenue.php?';

		$ret = array(
			'period' => $period,
			'cols' => $layout['cols'],
			'colspan' => count( $layout['cols'] ),
			'chart' => $layout['chart'],
			'projected' => $showProjected,
			'window' => $window,
			'windows' => array(),
			'rows' => array(),
			'url_actual' => $url.http_build_query( array_merge( $baseQuery, array( 'projected' => 0 ) ) ),
			'url_projected' => $url.http_build_query( array_merge( $baseQuery, array( 'projected' => 1 ) ) ),
			'url_reset_growth' => $url.http_build_query( array_diff_key( $baseQuery, array( 'next_growth' => 1 ) ) ),
			'hidden_window' => array_diff_key( $baseQuery, array( 'growth_window' => 1 ) ) + array( 'projected' => (int)$showProjected ),
			'hidden_next' => array_diff_key( $baseQuery, array( 'next_growth' => 1 ) ),
			'chart_json' => '',
		);
		foreach( $layout['windows'] as $w ) {
			$ret['windows'][$w] = tra( 'last' ).' '.$w.' '.tra( $w == 1 ? $layout['unit_one'] : $layout['unit'] );
		}

		$chart = array( 'rows' => array(), 'today' => array( 'row' => $forecast['cur_row'], 'col' => array_search( $forecast['cur_col'], $layout['cols'] ) ) );
		$growthLine = $forecast['window_used'].' '.tra( $forecast['window_used'] == 1 ? $layout['unit_one'] : $layout['unit'] ).' '.self::formatGrowth( $forecast['growth'] ).( is_null( $forecast['ytd_growth'] ) ? '' : ', '.tra( 'YTD' ).' '.self::formatGrowth( $forecast['ytd_growth'] ) );
		$nextGrowthShown = FALSE;

		foreach( $rowKeys as $row ) {
			$rowHash = array( 'label' => $rowLabel( $row ), 'open' => ( $row == $forecast['cur_row'] ), 'cells' => array(), 'next_growth' => NULL );
			$hasProjection = FALSE;
			foreach( $layout['cols'] as $col ) {
				$cell = NULL;
				if( $value = $values[$row][$col] ) {
					$cell = array(
						'rev_label' => self::formatMoney( $value['rev'] ),
						'rev_pct' => $max['rev'] ? max( 2, round( 100 * $value['rev'] / $max['rev'] ) ) : 0,
						'orders' => $value['orders'],
						'ord_pct' => $max['orders'] ? max( 2, round( 100 * $value['orders'] / $max['orders'] ) ) : 0,
						'avg_label' => $value['orders'] ? self::formatMoney( $value['rev'] / $value['orders'] ) : '',
						'stat_key' => '',
						'partial' => FALSE,
						'sofar_label' => '',
						'yoy' => NULL,
					);
					switch( $value['kind'] ) {
						case 'actual':
						case 'partial-actual':
							$cell['stat_key'] = $value['key'];
							$cell['partial'] = $value['kind'] == 'partial-actual';
							$cell['class'] = $cell['partial'] ? 'revenue-partial' : '';
							$prior = $cellValue( self::getMatrixPriorRow( $period, $row ), $col );
							if( !$cell['partial'] && $prior && $prior['kind'] == 'actual' && $prior['rev'] > 0 ) {
								$cell['yoy'] = $value['rev'] / $prior['rev'];
							}
							break;
						case 'partial':
							$cell['partial'] = TRUE;
							$cell['class'] = 'revenue-projected revenue-partial';
							$cell['sofar_label'] = self::formatMoney( $value['sofar'] );
							$cell['yoy'] = $value['yoy'];
							$hasProjection = TRUE;
							break;
						default:
							$cell['class'] = 'revenue-projected';
							$cell['yoy'] = $value['yoy'];
							$hasProjection = TRUE;
							break;
					}
					$cell['yoy_label'] = $cell['yoy'] ? self::formatGrowth( $cell['yoy'] ) : '';
					$cell['yoy_class'] = $cell['yoy'] >= 1 ? 'revenue-up' : 'revenue-down';
				}
				$rowHash['cells'][$col] = $cell;
			}

			// summary shown beside this row's chart
			$total = $rowTotal( $row );
			$priorTotal = $rowTotal( self::getMatrixPriorRow( $period, $row ) );
			$rowYear = (int)substr( $row, 0, 4 );
			$summary = array(
				'title' => $rowHash['label'].( $hasProjection ? ' '.tra( 'projected' ) : '' ),
				'total' => self::formatMoney( $total, TRUE ),
				'change' => $priorTotal ? self::formatGrowth( $total / $priorTotal ) : '',
				'prior_total' => self::formatMoney( $priorTotal, TRUE ),
				'lines' => array(),
			);
			if( $showProjected && $row == $forecast['cur_row'] ) {
				if( $period == 'Y-m-d' ) {
					$summary['lines'][] = $year.' '.tra( 'full year' ).' '.self::formatMoney( $forecast['full'], TRUE );
				} elseif( $forecast['low'] != $forecast['high'] ) {
					$summary['lines'][] = tra( 'range' ).' '.self::formatMoney( $forecast['low'], TRUE ).'–'.self::formatMoney( $forecast['high'], TRUE );
				}
				$summary['lines'][] = $growthLine;
			} elseif( $showProjected && $rowYear == $year + 1 ) {
				$summary['lines'][] = tra( 'growth' ).' '.self::formatGrowth( 1 + $forecast['next_growth'] ).' ('.( is_null( $nextGrowth ) ? tra( 'from' ).' '.$year : tra( 'set' ) ).')';
				if( !$nextGrowthShown ) {
					$rowHash['next_growth'] = array( 'value' => round( $forecast['next_growth'] * 100, 1 ), 'is_set' => !is_null( $nextGrowth ) );
					$nextGrowthShown = TRUE;
				}
			}
			$rowHash['summary'] = $summary;
			$ret['rows'][$row] = $rowHash;

			if( $layout['chart'] ) {
				$seriesRow = $row;
				for( $i = 0; $i < 3; $i++ ) {
					$priorRow = self::getMatrixPriorRow( $period, $seriesRow );
					if( empty( $chart['rows'][$seriesRow] ) ) {
						$points = array();
						foreach( $layout['cols'] as $col ) {
							$value = $cellValue( $seriesRow, $col );
							$points[] = $value ? array( round( $value['rev'], 2 ), $value['kind'] == 'actual' ? 'a' : 'p' ) : NULL;
						}
						$chart['rows'][$seriesRow] = array( 'label' => $rowLabel( $seriesRow ), 'prior' => $priorRow, 'points' => $points );
					}
					$seriesRow = $priorRow;
				}
			}
		}

		if( $layout['chart'] ) {
			global $gCommerceCurrencies;
			$currency = is_object( $gCommerceCurrencies ) ? $gCommerceCurrencies->getActiveCurrencyHash() : array();
			$chart['symbol_left'] = BitBase::getParameter( $currency, 'symbol_left', '' );
			$chart['symbol_right'] = BitBase::getParameter( $currency, 'symbol_right', '' );
			$ret['chart_json'] = json_encode( $chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		}
		return $ret;
	}

	private static function formatMoney( $pValue, $pCompact = FALSE ) {
		global $gCommerceCurrencies;
		$currency = is_object( $gCommerceCurrencies ) ? $gCommerceCurrencies->getActiveCurrencyHash() : array();
		$decimal = BitBase::getParameter( $currency, 'decimal_point', '.' );
		$thousands = BitBase::getParameter( $currency, 'thousands_point', ',' );
		if( $pCompact && abs( $pValue ) >= 1000000 ) {
			$number = number_format( $pValue / 1000000, 2, $decimal, $thousands ).'M';
		} elseif( $pCompact && abs( $pValue ) >= 1000 ) {
			$number = number_format( $pValue / 1000, 0, $decimal, $thousands ).'k';
		} else {
			$number = number_format( round( $pValue ), 0, $decimal, $thousands );
		}
		return BitBase::getParameter( $currency, 'symbol_left', '' ).$number.BitBase::getParameter( $currency, 'symbol_right', '' );
	}

	private static function formatGrowth( $pRatio ) {
		return ( $pRatio >= 1 ? '▲' : '▼' ).abs( round( ( $pRatio - 1 ) * 100 ) ).'%';
	}
	// }}}

	public static function getCustomerRevenue( $pParamHash ) {
		global $gBitDb;

		$bindVars['customers_id'] = $pParamHash['customers_id'];
		$sql = "SELECT SUM( co.`order_total` ) AS `total_revenue`, COUNT( co.`orders_id` ) AS `total_orders`
				FROM " . TABLE_ORDERS . " co
				WHERE co.`orders_status_id`>0 AND co.`customers_id`=?";
		return $gBitDb->getRow( $sql, $bindVars );
	}

	function getProductRevenue( $pParamHash ) {
		switch( $pParamHash['period'] ) {
			case 'day':
			break;
		}
	}

	function getRevenueByOption( $pParamHash ) {
		$ret = array();

		$bindVars = array();
		$selectSql = '';
		$whereSql = '';

		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		}

		if( !empty( $pParamHash['products_type'] ) ) {
			$whereSql .= ' AND cp.`products_type` = ?';
			$bindVars[] = $pParamHash['products_type'];
		}

		if( !empty( $pParamHash['delivery_country'] ) ) {
			$whereSql .= ' AND co.`delivery_country`=? ';
			$bindVars[] = $pParamHash['delivery_country'];
		}
		
		$sql = "SELECT $selectSql copa.`products_options_values_id` AS `hash_key`, copa.`products_options_values_id`, copa.`products_options_id`, copa.`products_options_name`, copa.`products_options_values_name`, SUM(cop.`products_quantity` * copa.`options_values_price`) AS `total_revenue`, SUM(cop.`products_quantity`) AS `total_units`
				FROM " . TABLE_ORDERS . " co
					INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(co.`orders_id`=cop.`orders_id`)
					INNER JOIN " . TABLE_ORDERS_PRODUCTS_ATTRIBUTES . " copa ON(cop.`orders_products_id`=copa.`orders_products_id`)
					INNER JOIN " . TABLE_PRODUCTS . " cp ON(cp.`products_id`=cop.`products_id`)
				WHERE co.`orders_status_id` > 0 $whereSql
				GROUP BY copa.`products_options_values_id`, copa.`products_options_name`, copa.`products_options_values_name`, copa.`products_options_id`
				ORDER BY copa.`products_options_name`, SUM(cop.`products_quantity`) DESC, copa.`products_options_values_name`";

		$ret = $this->mDb->getAll( $sql, $bindVars );
		return $ret;
	}

	function getMostValuableInterests( $pParamHash ) {
		$selectSql = '';
		$whereSql = '';
		$groupSql = '';
		$bindVars = array();
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$selectSql = ' ci.`interests_name` AS `hash_key`, ';
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$selectSql .= $this->reportDate( $pParamHash['period'], 'co.`date_purchased`' ).' AS `hash_key`, ';
			$groupSql .= ', '.$this->reportDate( $pParamHash['period'], 'co.`date_purchased`' );
			$sqlFunc = 'getAssoc';
		}

		if( !empty( $pParamHash['delivery_country'] ) ) {
			$whereSql .= ' AND co.`delivery_country`=? ';
			$bindVars[] = $pParamHash['delivery_country'];
		}
		
		$sql = "SELECT $selectSql ci.`interests_id`, ci.`interests_name`, SUM( co.`order_total` ) AS `total_revenue`, COUNT( co.`orders_id` ) AS `total_orders`
				FROM " . TABLE_CUSTOMERS_INTERESTS . " ci , " . TABLE_ORDERS . " co, " . TABLE_CUSTOMERS_INTERESTS_MAP . " cim 
				WHERE co.`orders_status_id`>0 
					AND cim.`customers_id`=co.`customers_id` 
					AND cim.`interests_id`=ci.`interests_id` 
					AND ci.`interests_id` = (SELECT cim2.`interests_id` FROM " . TABLE_CUSTOMERS_INTERESTS_MAP . " cim2 WHERE cim2.`customers_id`=co.`customers_id` AND cim2.`customers_id`=co.`customers_id` LIMIT 1)
					$whereSql
				GROUP BY ci.`interests_name`, ci.`interests_id` $groupSql
				ORDER BY SUM( co.`order_total`) DESC";
		$ret = $this->mDb->getAssoc( $sql, $bindVars );
		return $ret;
	}

	function getMostValuableCustomers( $pParamHash ) {
		global $gBitSystem;

		$keySql = '';
		$selectSql = '';
		$whereSql = '';
		$groupSql = '';
		$joinSql = '';
		$bindVars = array();
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$keySql .= $this->reportDate( $pParamHash['period'], 'co.`date_purchased`' ).' AS `hash_key`, ';
			$groupSql .= ', '.$this->reportDate( $pParamHash['period'], 'co.`date_purchased`' );
			$sqlFunc = 'getAssoc';
		}

		if( !empty( $pParamHash['delivery_country'] ) ) {
			$whereSql .= ' AND co.`delivery_country`=? ';
			$bindVars[] = $pParamHash['delivery_country'];
		}
		
		if( $gBitSystem->isPackageActive( 'stats' ) ) {
			$selectSql .= " , sru.`referer_url` ";
			$joinSql .= " LEFT JOIN `".BIT_DB_PREFIX."stats_referer_users_map` srum ON (srum.`user_id`=uu.`user_id`) 
						  LEFT JOIN `".BIT_DB_PREFIX."stats_referer_urls` sru ON (sru.`referer_url_id`=srum.`referer_url_id`) ";
			$groupSql .= $selectSql;
		}

		BitBase::prepGetList( $pParamHash );
		$sql = "SELECT $keySql co.`customers_id`, uu.`registration_date`, SUM( co.`order_total`) AS `total_revenue`, COUNT( co.`orders_id` ) AS `total_orders` $selectSql
				FROM " . TABLE_ORDERS . " co 
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (co.`customers_id`=uu.`user_id`)
					$joinSql
				WHERE co.`orders_status_id`>0 $whereSql 
				GROUP BY co.`customers_id`, uu.`registration_date` $groupSql
				ORDER BY SUM( co.`order_total`) DESC";
		if( $rs = $this->mDb->query( $sql, $bindVars, $pParamHash['max_records'] ) ) {
			while( $row = $rs->fetchRow() ) {
				$ret[current($row)] = $row;
			}
		}
		return $ret;
	}

	function getCustomerConversions( $pParamHash ) {
		$ret = array();

		// #### Total Registrations
		$sqlFunc = 'getRow';
		$selectSql = '';
		$whereSql = '';
		$bindVars = array();
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' WHERE '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$sqlFunc = 'getAssoc';
			// foo selection is to force hash with keys to be selected, else a simple array is returned with just registeration count
			$selectSql .= $this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) ).' AS `hash_key`, 1 AS `foo`, ';
			$whereSql .= ' GROUP BY '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) );
		}
		$sql = "SELECT $selectSql COUNT( DISTINCT `user_id` ) as `new_registrations`
				FROM `".BIT_DB_PREFIX."users_users` uu
				$whereSql";
		$ret = array_merge_recursive( $ret, $this->mDb->$sqlFunc( $sql, $bindVars ) );


		// #### All Customers That Created Products
		$sqlFunc = 'getRow';
		$selectSql = '';
		$whereSql = '';
		$bindVars = array( 'bitproduct' );
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$sqlFunc = 'getAssoc';
			$selectSql .= $this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' AS `hash_key`, ';
			$whereSql .= ' GROUP BY '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) );
		}
		$sql = "SELECT $selectSql COUNT( DISTINCT( lc.`user_id` ) ) AS `all_customers_that_created_products`, COUNT( lc.`content_id` ) AS `new_products_created_by_all_customers`
				FROM `".BIT_DB_PREFIX."liberty_content` lc
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (lc.`user_id`=uu.`user_id`)
				WHERE `content_type_guid`=? $whereSql";
		$ret = array_merge_recursive( $ret, $this->mDb->$sqlFunc( $sql, $bindVars ) );

		// #### New Customers That Created Products
		$sqlFunc = 'getRow';
		$selectSql = '';
		$whereSql = '';
		$bindVars = array( 'bitproduct' );
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$sqlFunc = 'getAssoc';
			$selectSql .= $this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' AS `hash_key`, ';
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) ).' = '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) );
			$whereSql .= ' GROUP BY '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) );
		}
		$sql = "SELECT $selectSql COUNT( DISTINCT( lc.`user_id` ) ) AS `new_customers_that_created_products`, COUNT( lc.`content_id` ) AS `new_products_created_by_new_customers`
				FROM `".BIT_DB_PREFIX."liberty_content` lc
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (lc.`user_id`=uu.`user_id`)
				WHERE `content_type_guid`=? $whereSql";
		$ret = array_merge_recursive( $ret, $this->mDb->$sqlFunc( $sql, $bindVars ) );

		// #### New Products Purchased By All Customers
		$sqlFunc = 'getRow';
		$selectSql = '';
		$whereSql = '';
		$bindVars = array( 'bitproduct' );
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$sqlFunc = 'getAssoc';
			$selectSql .= $this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).', ';
			$whereSql .= ' GROUP BY '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) );
		}

		if( !empty( $pParamHash['products_type'] ) ) {
			$whereSql .= ' AND cp.`products_type` = ?';
			$bindVars[] = $pParamHash['products_type'];
		}

		$sql = "SELECT $selectSql COUNT( DISTINCT cop.`products_id` ) AS `new_products_purchased_by_all_customers`, COUNT( DISTINCT( lc.`user_id` ) ) AS `all_customers_that_purchased_new_products`
				FROM `".BIT_DB_PREFIX."liberty_content` lc
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (lc.`user_id`=uu.`user_id`)
					INNER JOIN " . TABLE_PRODUCTS . " cp ON(lc.`content_id`=cp.`content_id`)
					INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(cp.`products_id`=cop.`products_id`)
					INNER JOIN " . TABLE_ORDERS . " co ON(co.`orders_id`=cop.`orders_id`)
				WHERE `content_type_guid`=? AND co.`orders_status_id` > 0 $whereSql";
		$ret = array_merge_recursive( $ret, $this->mDb->$sqlFunc( $sql, $bindVars ) );

		// #### New Product Purchased By New Customers
		$sqlFunc = 'getRow';
		$selectSql = '';
		$whereSql = '';
		$bindVars = array( 'bitproduct' );
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$selectSql .= $this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) ).' AS `hash_key`, ';
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'uu.`registration_date`' ) ).' = '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) );
			$whereSql .= ' GROUP BY '.$this->reportDate( $pParamHash['period'], $this->mDb->SqlIntToTimestamp( 'lc.`created`' ) );
			$sqlFunc = 'getAssoc';
		}
		$sql = "SELECT $selectSql COUNT( DISTINCT cop.`products_id` ) AS `new_products_purchased_by_new_customers`, COUNT( DISTINCT( lc.`user_id` ) ) AS `new_customers_that_purchased_new_products`
				FROM `".BIT_DB_PREFIX."liberty_content` lc
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (lc.`user_id`=uu.`user_id`)
					INNER JOIN " . TABLE_PRODUCTS . " cp ON(lc.`content_id`=cp.`content_id`)
					INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(cp.`products_id`=cop.`products_id`)
					INNER JOIN " . TABLE_ORDERS . " co ON(co.`orders_id`=cop.`orders_id`)
				WHERE `content_type_guid`=? AND co.`orders_status_id` > 0 $whereSql";
		$ret = array_merge_recursive( $ret, $this->mDb->$sqlFunc( $sql, $bindVars ) );

		// #### Unique Totals
		$sqlFunc = 'getRow';
		$selectSql = '';
		$whereSql = '';
		$bindVars = array();
		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		} elseif( !empty( $pParamHash['period'] ) ) {
			$selectSql .= $this->reportDate( $pParamHash['period'], 'co.`date_purchased`' ).' AS `hash_key`, ';
			$whereSql .= ' GROUP BY '.$this->reportDate( $pParamHash['period'], 'co.`date_purchased`' );
			$sqlFunc = 'getAssoc';
		}
		$sql = "SELECT $selectSql COUNT( DISTINCT( `products_id` ) ) AS `unique_products_ordered`, COUNT( co.`orders_id` ) AS `total_orders`
				FROM " . TABLE_ORDERS_PRODUCTS . " cop 
					INNER JOIN " . TABLE_ORDERS . " co ON (co.`orders_id`=cop.`orders_id`) 
				WHERE co.`orders_status_id`>0 $whereSql";
		$ret = array_merge_recursive( $ret, $this->mDb->$sqlFunc( $sql, $bindVars ) );

		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
		} elseif( !empty( $pParamHash['period'] ) ) {
			$maxStats = array();
			foreach( array_keys( $ret ) as $periodKey ) {
				if( is_array( $ret[$periodKey] ) ) {
					foreach( array_keys( $ret[$periodKey] ) as $statKey ) {
						if( empty( $maxStats[$statKey] ) || $maxStats[$statKey] < $ret[$periodKey][$statKey] ) {
							$maxStats[$statKey] = $ret[$periodKey][$statKey];
						}
					}
				}
			}
			$ret['max_stats'] = $maxStats;
		}

		return $ret;
	}

	function getRevenueByType( $pParamHash ) {
		$ret = array();

		$bindVars = array();
		$whereSql = '';

		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
		}

		if( !empty( $pParamHash['date_from'] ) ) {
			$whereSql .= ' AND co.`date_purchased` >= ? ';
			$bindVars[] = $pParamHash['date_from'];
		}
 
		if( !empty( $pParamHash['date_to'] ) ) {
			$whereSql .= ' AND co.`date_purchased` <= ? ';
			$bindVars[] = $pParamHash['date_to'];
		}
 
		if( !empty( $pParamHash['products_model'] ) ) {
			$whereSql .= ' AND cp.`products_model` = ?';
			$bindVars[] = $pParamHash['products_model'];
		}

		if( !empty( $pParamHash['products_type'] ) ) {
			$whereSql .= ' AND cp.`products_type` = ?';
			$bindVars[] = $pParamHash['products_type'];
		}

		if( !empty( $pParamHash['delivery_country'] ) ) {
			$whereSql .= ' AND co.`delivery_country`=? ';
			$bindVars[] = $pParamHash['delivery_country'];
		}
		
		$sql = "SELECT cpt.`type_id`, cpt.`type_name`, cpt.`type_class`, COALESCE( cop.`products_model`, cp.`products_model` ) AS `co_products_model`, SUM(cop.`products_quantity` * cop.`products_price`) AS `total_revenue`, SUM(cop.`products_quantity`) AS `total_units`
				FROM " . TABLE_ORDERS . " co
					INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(co.`orders_id`=cop.`orders_id`)
					INNER JOIN " . TABLE_PRODUCTS . " cp ON(cp.`products_id`=cop.`products_id`)
					INNER JOIN " . TABLE_PRODUCT_TYPES . " cpt ON(cpt.`type_id`=cp.`products_type`)
				WHERE co.`orders_status_id` > 0 $whereSql
				GROUP BY cpt.`type_id`, cpt.`type_name`, cpt.`type_class`, `co_products_model`
				ORDER BY SUM(cop.`products_quantity` * cop.`products_price`) DESC";

		if( $rs = $this->mDb->query( $sql, $bindVars ) ) {
			while( $row = $rs->fetchRow() ) {
				$row['products_model'] = $row['co_products_model']; // The coalesced column name for GROUP BY back to default
				$ret[$row['type_id']]['models'][$row['co_products_model']] = $row;
				@$ret[$row['type_id']]['totals']['type_name'] = $row['type_name'];
				@$ret[$row['type_id']]['totals']['type_class'] = $row['type_class'];
				@$ret[$row['type_id']]['totals']['total_units'] += $row['total_units'];
				@$ret[$row['type_id']]['totals']['total_revenue'] += $row['total_revenue'];
			}
		}

		return $ret;
	}

	function getRevenueByReferer( &$pParamHash ) {
		$ret = array();

		$bindVars = array();
		$whereSql = '';

		if( empty( $pParamHash['sort_mode'] ) ) {
			$pParamHash['sort_mode'] = 'revenue_desc';
		}

		BitBase::prepGetList( $pParamHash );

		if( !empty( $pParamHash['period'] ) && !empty( $pParamHash['timeframe'] ) ) {
			$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' = ?';
			$bindVars[] = $pParamHash['timeframe'];
			if( !empty( $pParamHash['new_reg'] ) ) {
				$whereSql .= ' AND '.$this->reportDate( $pParamHash['period'], $this->mDb->SQLIntToTimestamp( 'uu.`registration_date`' ) ).' = ?';
				$bindVars[] = $pParamHash['timeframe'];
			}
		}

		if( !empty( $pParamHash['delivery_country'] ) ) {
			$whereSql .= ' AND co.`delivery_country`=? ';
			$bindVars[] = $pParamHash['delivery_country'];
		}
		
		if( !empty( $pParamHash['include'] ) ) {
			$includes = explode( ',', $pParamHash['include'] );
			foreach( $includes  as $in ) {
				$whereSql .= " AND LOWER( `referer_url` ) LIKE ? ";
				$bindVars[] = '%'.strtolower( trim( urlencode( $in ) ) ).'%';
			}
/*
			// OR the terms

			$max = count( $includes );
			for( $i = 0; $i < $max; $i++ ) {
				$whereSql .= " LOWER( `referer_url` ) LIKE ? ";
				$bindVars[] = '%'.strtolower( trim( urlencode( $includes[$i] ) ) ).'%';
				if( $i <  $max - 1 ) {
					$whereSql .= ' OR ';
				}
			}
			$whereSql .= ' ) ';
*/
		}

		if( !empty( $pParamHash['exclude'] ) ) {
			$excludes = explode( ',', $pParamHash['exclude'] );
			foreach( $excludes  as $ex ) {
				$whereSql .= " AND LOWER( `referer_url` ) NOT LIKE ? ";
				$bindVars[] = '%'.strtolower( trim( urlencode( $ex ) ) ).'%';
			}
		}

		$sql = "SELECT sru.`referer_url`, co.`customers_id`, SUM(cop.`products_quantity` * cop.`products_price`) AS `total_revenue`, SUM(cop.`products_quantity`) AS `total_units`, COUNT(co.`orders_id`) AS `total_orders`
				FROM " . TABLE_ORDERS . " co
					INNER JOIN " . TABLE_ORDERS_PRODUCTS . " cop ON(co.`orders_id`=cop.`orders_id`)
					INNER JOIN " . TABLE_PRODUCTS . " cp ON(cp.`products_id`=cop.`products_id`)
					INNER JOIN " . TABLE_PRODUCT_TYPES . " cpt ON(cpt.`type_id`=cp.`products_type`)
					INNER JOIN `".BIT_DB_PREFIX."users_users` uu ON (uu.`user_id`=co.`customers_id`) 
					INNER JOIN `".BIT_DB_PREFIX."stats_referer_users_map` srum ON (srum.`user_id`=co.`customers_id`) 
					INNER JOIN `".BIT_DB_PREFIX."stats_referer_urls` sru ON (sru.`referer_url_id`=srum.`referer_url_id`) 
				WHERE co.`orders_status_id` > 0 $whereSql
				GROUP BY sru.`referer_url`, co.`customers_id`
				ORDER BY SUM(cop.`products_quantity` * cop.`products_price`)";

		$rows = $this->mDb->getAll( $sql, $bindVars );
		foreach( $rows as $row ) {
			if( $urlHash = parse_url( $row['referer_url'] ) ) {
				@$ret['hosts'][$urlHash['host']]['revenue'] += $row['total_revenue'];
				@$ret['hosts'][$urlHash['host']]['units'] += $row['total_units'];
				@$ret['hosts'][$urlHash['host']]['orders'] += $row['total_orders'];
				@$ret['hosts'][$urlHash['host']]['customers']++;
				if( !empty( $urlHash['query'] ) && $searchTerm = (strpos( $urlHash['query'], 'q=' ) !== FALSE ? 'q' : (strpos( $urlHash['query'], 'p=' ) !== FALSE ? 'p' : FALSE)) ) {
					parse_str( $urlHash['query'] );
					if( !empty( $$searchTerm ) ) {	
						$urlKey = $$searchTerm;
					}
				} else {
					$urlKey = $row['referer_url'];
					@$ret['hosts'][$urlHash['host']]['referer_urls'][$row['referer_url']]++;
				}
				@$ret['hosts'][$urlHash['host']]['refs'][$urlKey]['revenue'] += $row['total_revenue'];
				@$ret['hosts'][$urlHash['host']]['refs'][$urlKey]['units'] += $row['total_units'];
				@$ret['hosts'][$urlHash['host']]['refs'][$urlKey]['orders'] += $row['total_orders'];
				@$ret['hosts'][$urlHash['host']]['refs'][$urlKey]['customers'] ++;

				@$ret['totals']['revenue'] += $row['total_revenue'];
				@$ret['totals']['units'] += $row['total_units'];
				@$ret['totals']['orders'] += $row['total_orders'];
				@$ret['totals']['customers']++;
			}
		}

		if( !empty( $ret['hosts'] ) ) {
			$sortFunction = 'commerce_statistics_referer_sort_'.$pParamHash['sort_mode'];
			if( function_exists( $sortFunction ) ) {
				uasort( $ret['hosts'], $sortFunction );
				foreach( array_keys( $ret['hosts'] ) as $key ) {
					uasort( $ret['hosts'][$key]['refs'], $sortFunction );
				}
			}
		}

		return $ret;
	}


	function getSalesAndIncome( $pParamHash ) {
		$ret = array();

		$bindVars = array();

		if( empty( $pParamHash['period'] ) ) {
			$pParamHash['period'] = 'Y-m';
		}

		$period = ', '.$this->reportDate( $pParamHash['period'], '`date_purchased`' ).' as `period` ';

		// coupon value is stored as positive, gift_certificate is stored as negative
		$sql = "SELECT co.`orders_id`, co.`date_purchased`, co.`order_total`, cotgc.`orders_value` AS `gift_certificate`, (cotcp.`orders_value` * -1) AS `coupon_discount` $period
				FROM `".BIT_DB_PREFIX."com_orders` co 
					LEFT JOIN `".BIT_DB_PREFIX."com_orders_total` cotcp ON (co.`orders_id`=cotcp.`orders_id` AND cotcp.`class`='ot_coupon')
					LEFT JOIN `".BIT_DB_PREFIX."com_orders_total` cotgc ON (co.`orders_id`=cotgc.`orders_id` AND cotgc.`class`='ot_gv')
				WHERE co.`orders_status_id` > 0
				ORDER BY co.`orders_id` DESC";

		if( $rs = $this->mDb->query( $sql, $bindVars ) ) {
			while( $row = $rs->fetchRow() ) {
				$sql = "SELECT SUM(cop.`products_cogs`) AS `cogs`, SUM((cop.`products_price` - cop.`products_wholesale`) * cop.`products_quantity`) AS wholesale_gross, SUM((cop.`products_wholesale` - cop.`products_cogs`) * cop.`products_quantity`) AS `supply_gross`
						FROM `".BIT_DB_PREFIX."com_orders_products` cop
						WHERE cop.`orders_id`=?";
				$ret['orders'][$row['orders_id']] = array_merge( $row, $this->mDb->getRow( $sql, array( $row['orders_id'] ) ) );
				$ret['orders'][$row['orders_id']]['wholesale_net'] = $ret['orders'][$row['orders_id']]['wholesale_gross'] + $ret['orders'][$row['orders_id']]['gift_certificate'] + $ret['orders'][$row['orders_id']]['coupon_discount'] ;

				@$ret['totals'][$row['period']]['gift_certificate'] += $ret['orders'][$row['orders_id']]['gift_certificate'];
				@$ret['totals'][$row['period']]['coupon_discount'] += $ret['orders'][$row['orders_id']]['coupon_discount'];
				@$ret['totals'][$row['period']]['wholesale_gross'] += $ret['orders'][$row['orders_id']]['wholesale_gross'];
				@$ret['totals'][$row['period']]['wholesale_net'] += $ret['orders'][$row['orders_id']]['wholesale_net'];


				@$ret['totals']['sum']['gift_certificate'] += $ret['orders'][$row['orders_id']]['gift_certificate'];
				@$ret['totals']['sum']['coupon_discount'] += $ret['orders'][$row['orders_id']]['coupon_discount'];
				@$ret['totals']['sum']['wholesale_gross'] += $ret['orders'][$row['orders_id']]['wholesale_gross'];
				@$ret['totals']['sum']['wholesale_net'] += $ret['orders'][$row['orders_id']]['wholesale_net'];
				
			}
		}
		return ( $ret );	
	}
}

function commerce_statistics_referer_sort_revenue_desc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'revenue' ); }
function commerce_statistics_referer_sort_revenue_asc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'revenue', 1 ); }
function commerce_statistics_referer_sort_orders_desc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'orders' ); }
function commerce_statistics_referer_sort_orders_asc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'orders', 1 ); }
function commerce_statistics_referer_sort_units_desc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'units' ); }
function commerce_statistics_referer_sort_units_asc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'units', 1 ); }
function commerce_statistics_referer_sort_customers_desc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'customers' ); }
function commerce_statistics_referer_sort_customers_asc($a, $b) { return commerce_statistics_referer_sort( $a, $b, 'customers', 1 ); }

function commerce_statistics_referer_sort( $a, $b, $pSort='revenue', $pDirection='-1' ) {
    if ($a[$pSort] == $b[$pSort]) {
        return 0;
    }
    return ( $a[$pSort] < $b[$pSort] ) ? $pDirection * -1 : $pDirection * 1;
}

// }}} 

CommerceStatistics::loadSingleton();

