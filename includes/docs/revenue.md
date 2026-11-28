# Revenue matrix and projection

`admin/revenue.php?display=matrix&period=<period>` draws aggregate revenue as a grid.
`CommerceStatistics::getRevenueMatrix()` builds the whole grid, so
`templates/admin_revenue_matrix.tpl` has no interval branches. `js/revenue_matrix.js` only draws the
charts. The sidebar on `admin/index.php` (`admin/revenue_inc.php`) links a Matrix for every interval.

## Layout

`getAggregateRevenue()` keys are `TO_CHAR` strings built by ADOdb `SQLDate()`. Each key is
`<row>-<col>`:

| Period | Row | Columns | Key example |
|---|---|---|---|
| `Y-m-d` | month `YYYY-mm` | `01`–`31` | `2026-11-27` |
| `Y-\WeekW` | year | `Week01`–`Week53` | `2026-Week48` |
| `Y-m` | year | `01`–`12` | `2026-11` |
| `Y-\QQ` | year | `Q1`–`Q4` | `2026-Q4` |
| `Y-` | year | one empty column | `2026-` |

The prior-year cell is the same column in the row one year earlier (`getMatrixPriorRow()`).

Weeks are Postgres `WW`: 7-day blocks counted from 1 January, so Week53 is a 1–2 day stub. They are
not ISO weeks, so PHP `date('W')` does not match. `getMatrixCell()` uses `floor(date('z')/7)+1`.
`getMatrixPeriods()` walks every day of a year to list the periods. This keeps stubs, February and
leap days the same as the SQL grouping.

## Forecast (`getRevenueForecast()`)

- **Growth**: the sum over the last *K* complete periods ÷ the same periods a year earlier.
  - Revenue and orders get separate rates.
  - The current (partial) period and stubs shorter than half the longest period are skipped.
  - Early in the year the window reaches back into last year.
  - *K* comes from `growth_window`, limited to the layout's list. Defaults: 28 days, 8 weeks,
    2 months, 1 quarter.
- **Remaining periods this year**: last year's same period × growth. The projected average order is
  projected revenue ÷ projected orders.
- **Full year**: actual from completed periods + the projections. The range's other end uses
  year-to-date growth. Until a completed period this year has a prior-year match there is no YTD
  rate and no range.
- **Next year**: this year (actual where the period is complete, projected otherwise) × (1 + g).
  - g defaults to this year's projected total ÷ last year's total − 1.
  - `next_growth=<percent>` overrides it, limited to −90%…1000%.
- **Yearly** (`Y-`) is forecast from monthly periods and then summed, so its growth reads in months.

A prior-year value of 0 or missing (for example 29 February) gives no YoY figure and no projection
for that cell. The leap day inflates February's monthly growth a little in a leap year.

## Request parameters

- `projected=0` shows actual numbers only and hides future rows.
- `growth_window`: the *K* above.
- `next_growth`: next year's growth in percent.

Links and forms carry all three. The current year's chart opens by default. Each row's
`fa-chart-line` button opens that row's chart, one at a time, against the two years before it.
