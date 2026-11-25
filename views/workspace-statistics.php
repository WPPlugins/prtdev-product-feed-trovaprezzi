<?php if (!defined('ABSPATH')) { exit; } ?>
<div class="tpz-dashboard tpz-stats-hidden">
    <!-- OVERLAY LOADING -->
    <div id="tpz-loading-overlay">
      <div class="tpz-loader">
        <div class="tpz-loader-orbit"></div>
        <div class="tpz-loader-core"></div>
        <div><?php echo esc_html($prtdft_stats_text['loading']); ?></div>
      </div>
    </div>

  <h1><?php echo esc_html($prtdft_stats_text['title']); ?></h1>
  <p>
    <?php echo esc_html($prtdft_stats_text['intro']); ?>
  </p>

  <!-- FILTRI -->
  <div class="tpz-filters">
    <label><?php echo esc_html($prtdft_stats_text['period']); ?></label>
    <button type="button" data-range="7" class="tpz-active"><?php echo esc_html($prtdft_stats_text['last_week']); ?></button>
    <button type="button" data-range="30"><?php echo esc_html($prtdft_stats_text['last_month']); ?></button>
    <button type="button" data-range="90"><?php echo esc_html($prtdft_stats_text['last_3_months']); ?></button>
    <button type="button" data-range="365"><?php echo esc_html($prtdft_stats_text['last_year']); ?></button>

    <label style="margin-left:12px;"><?php echo esc_html($prtdft_stats_text['from']); ?></label>
    <input type="date" id="tpz-from">
    <label><?php echo esc_html($prtdft_stats_text['to']); ?></label>
    <input type="date" id="tpz-to">

    <button type="button" id="tpz-apply"><?php echo esc_html($prtdft_stats_text['apply']); ?></button>
  </div>

  <!-- KPI -->
  <div class="tpz-kpi-grid">
    <div class="tpz-kpi-card">
      <div class="tpz-kpi-label"><?php echo esc_html($prtdft_stats_text['orders_tpz']); ?></div>
      <div class="tpz-kpi-value" id="tpz-kpi-orders-tpz" data-raw="0">-</div>
      <div class="tpz-kpi-sub" id="tpz-kpi-orders-share">-</div>
    </div>
    <div class="tpz-kpi-card">
      <div class="tpz-kpi-label"><?php echo esc_html($prtdft_stats_text['revenue_tpz']); ?></div>
      <div class="tpz-kpi-value" id="tpz-kpi-revenue-tpz" data-raw="0">-</div>
      <div class="tpz-kpi-sub" id="tpz-kpi-revenue-share">-</div>
    </div>
    <div class="tpz-kpi-card tpz-kpi-clicks">
      <div class="tpz-kpi-label"><?php echo esc_html($prtdft_stats_text['clicks_tpz']); ?></div>
      <div class="tpz-kpi-value" id="tpz-kpi-clicks-tpz" data-raw="0">-</div>
      <div class="tpz-kpi-sub" id="tpz-kpi-clicks-range"><?php echo esc_html($prtdft_stats_text['selected_period']); ?></div>
    </div>
    <div class="tpz-kpi-card">
      <div class="tpz-kpi-label"><?php echo esc_html($prtdft_stats_text['aov_tpz']); ?></div>
      <div class="tpz-kpi-value" id="tpz-kpi-aov-tpz" data-raw="0">-</div>
      <div class="tpz-kpi-sub" id="tpz-kpi-aov-compare">-</div>
    </div>
    <div class="tpz-kpi-card">
      <div class="tpz-kpi-label"><?php echo esc_html($prtdft_stats_text['cr_tpz']); ?></div>
      <div class="tpz-kpi-value" id="tpz-kpi-cr-tpz" data-raw="0">-</div>
      <div class="tpz-kpi-sub" id="tpz-kpi-clicks-sessions">-</div>
    </div>
    <div class="tpz-kpi-card">
      <div class="tpz-kpi-label"><?php echo esc_html($prtdft_stats_text['products_sold_tpz']); ?></div>
      <div class="tpz-kpi-value" id="tpz-kpi-products-tpz" data-raw="0">-</div>
      <div class="tpz-kpi-sub"><?php echo esc_html($prtdft_stats_text['distinct_skus']); ?></div>
    </div>
  </div>

  <!-- GRAFICI PRINCIPALI -->
  <div class="tpz-section-title"><?php echo esc_html($prtdft_stats_text['trend_title']); ?></div>
  <div class="tpz-charts-grid">
    <div class="tpz-chart-card">
      <div style="font-size:13px;font-weight:500;margin-bottom:6px;">
        <?php echo esc_html($prtdft_stats_text['clicks_orders_time']); ?>
      </div>
      <canvas id="tpz-orders-line-chart" height="120"></canvas>
    </div>
    <div class="tpz-chart-card">
      <div style="font-size:13px;font-weight:500;margin-bottom:6px;">
        <?php echo esc_html($prtdft_stats_text['revenue_share_title']); ?>
      </div>
      <canvas id="tpz-share-pie-chart" height="120"></canvas>
    </div>
  </div>

  <div class="tpz-section-title"><?php echo esc_html($prtdft_stats_text['products']); ?></div>
  <div class="tpz-charts-grid">
    <div class="tpz-chart-card">
      <div style="font-size:13px;font-weight:500;margin-bottom:6px;">
        <?php echo esc_html($prtdft_stats_text['top_sold_title']); ?>
      </div>
      <canvas id="tpz-top-sold-chart" height="160"></canvas>
    </div>
    <div class="tpz-chart-card">
      <div style="font-size:13px;font-weight:500;margin-bottom:6px;">
        <?php echo esc_html($prtdft_stats_text['top_clicked_title']); ?>
      </div>
      <canvas id="tpz-top-clicked-chart" height="160"></canvas>
    </div>
  </div>

  <div class="tpz-section-title">
    <?php echo esc_html($prtdft_stats_text['low_conversion_title']); ?>
    <span class="tpz-badge"><?php echo esc_html($prtdft_stats_text['optimize_badge']); ?></span>
  </div>
  <div class="tpz-chart-card tpz-chart-card--low-conv">
    <canvas id="tpz-low-conversion-scatter"></canvas>
  </div>

  <!-- TABELLA -->
  <div class="tpz-section-title"><?php echo esc_html($prtdft_stats_text['product_list']); ?></div>
  <div class="tpz-table-wrapper">
    <table class="tpz-table" id="tpz-table-top-sold">
      <thead>
        <tr>
          <th><?php echo esc_html($prtdft_stats_text['product']); ?></th>
          <th><?php echo esc_html($prtdft_stats_text['clicks_table']); ?></th>
          <th><?php echo esc_html($prtdft_stats_text['orders_table']); ?></th>
          <th><?php echo esc_html($prtdft_stats_text['qty_table']); ?></th>
          <th><?php echo esc_html($prtdft_stats_text['revenue_table']); ?></th>
          <th>CR</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>

  <div class="tpz-section-title"><?php echo esc_html($prtdft_stats_text['heatmap_title']); ?></div>
  <div class="tpz-chart-card">
    <div id="tpz-heatmap" class="tpz-heatmap-grid"></div>
  </div>

  <p class="tpz-footer-note">
    <?php echo esc_html($prtdft_stats_text['footer_note']); ?>
  </p>
</div>

