<?php
/**
 * Single template for Employer
 */
if (!defined('ABSPATH')) exit;

get_header();

if (have_posts()) :
  while (have_posts()) : the_post();

    $employer_id = get_the_ID();
    
    // Helper: safe int from ACF
    $acf_int = function($key, $post_id = null) {
    $v = get_field($key, $post_id);
    return is_numeric($v) ? (int) $v : 0;
    };

    // Helper: compute totals and rates for a stat post
    $build_usics_row = function($post_id) use ($acf_int) {
    $ia = $acf_int('initial_approval', $post_id);
    $id = $acf_int('initial_denial', $post_id);
    $ca = $acf_int('continuing_approval', $post_id);
    $cd = $acf_int('continuing_denial', $post_id);

    $total_approval = $ia + $ca;
    $total_denial   = $id + $cd;
    $total_cases    = $total_approval + $total_denial;

    $approval_rate = $total_cases > 0 ? round(($total_approval / $total_cases) * 100, 2) : null;
    $denial_rate   = $total_cases > 0 ? round(($total_denial / $total_cases) * 100, 2) : null;

    return [
        'ia' => $ia,
        'id' => $id,
        'ca' => $ca,
        'cd' => $cd,
        'ta' => $total_approval,
        'td' => $total_denial,
        'ar' => $approval_rate,
        'dr' => $denial_rate,
  ];
};

    
    wp_enqueue_script('chartjs');
    
    echo '<main class="site-main">';
    echo '<article class="employer-single">';
    echo '<header class="employer-header">';
    echo '<h1>' . esc_html(get_the_title()) . '</h1>';

    $industry_terms = get_the_terms($employer_id, 'industry');

    if (!is_wp_error($industry_terms) && !empty($industry_terms)) {
    $t = $industry_terms[0];
    $url = get_term_link($t);

    if (!is_wp_error($url)) {
    echo '<p><strong>Industry:</strong> 
      <a href="' . esc_url($url) . '">
        ' . esc_html($t->name) . '
      </a>
    </p>';
      } else {
        echo '<p><strong>Industry:</strong> ' . esc_html($t->name) . '</p>';
    }
    }

    $stats_query = new WP_Query([
      'post_type'      => 'employer-year-stat',
      'posts_per_page' => -1,
      'post_status'    => 'publish',
      'meta_query'     => [
        [
          'key'     => 'employer_ref',
          'value'   => $employer_id,
          'compare' => '=',
        ],
      ],
      'orderby'        => 'meta_value_num',
      'meta_key'       => 'fiscal_year',
      'meta_type'       => 'NUMERIC',
      'order'          => 'DESC',
      'no_found_rows'  => true,
    ]);
    
    echo '<section class="employer-year-stats">';
    echo '<h2>Year stats</h2>';
    
    $summary_html = '';

if (!empty($stats_query->posts)) {
  // Because your query is ordered by fiscal_year DESC,
  // the first post is the latest year
  $latest_post_id = $stats_query->posts[0]->ID;

  $latest_year = (int) get_field('fiscal_year', $latest_post_id);
  $latest_row = $build_usics_row($latest_post_id);
  $latest_year_approved = (int) $latest_row['ta'];

 
  $latest_year_approved = is_numeric($latest_year_approved) ? (int) $latest_year_approved : 0;

  $employer_name = get_the_title($employer_id);

  if (!empty($latest_year) && $latest_year_approved > 0) {

   $all_stats = new WP_Query([
  'post_type'      => 'employer-year-stat',
  'posts_per_page' => -1,
  'post_status'    => 'publish',
  'fields'         => 'ids',
  'meta_query'     => [
    'relation' => 'AND',
    [
      'key'     => 'fiscal_year',
      'value'   => (int) $latest_year,
      'compare' => '=',
      'type'    => 'NUMERIC',
    ],
    [
      'key'     => 'employer_ref',
      'compare' => 'EXISTS',
    ],
    [
      'key'     => 'employer_ref',
      'value'   => '',
      'compare' => '!=',
    ],
  ],
  'no_found_rows' => true,
]);

    $all_counts = [];
    if (!empty($all_stats->posts)) {
      foreach ($all_stats->posts as $stat_id) {
        $row = $build_usics_row($stat_id);
        $c = (int) $row['ta'];
        $c = is_numeric($c) ? (int) $c : 0;
        if ($c > 0) $all_counts[] = $c;
      }
    }

    $total_employers = count($all_counts);
    $total_approved_nationwide = array_sum($all_counts);

    if ($total_employers > 0 && $total_approved_nationwide > 0) {

      $approved_count = (int) $latest_year_approved;

      $employers_above = 0;
      foreach ($all_counts as $c) {
        if ($c > $approved_count) $employers_above++;
      }

      $rank = $employers_above + 1;
      $top_percent = ($rank / $total_employers) * 100;
      $share_pct = ($approved_count / $total_approved_nationwide) * 100;

      if ($top_percent <= 1) {
        $volume_band_label = 'the highest employer volume band';
      } elseif ($top_percent <= 3) {
        $volume_band_label = 'a top tier employer volume band';
      } elseif ($top_percent <= 5) {
        $volume_band_label = 'an upper employer volume band';
      } elseif ($top_percent <= 10) {
        $volume_band_label = 'a strong employer volume band';
      } else {
        $volume_band_label = 'a standard employer volume band';
      }

      $sentence =
        '<span class="h1b-line"><strong>' . esc_html($employer_name) . '</strong> ranks in the top '
        . '<strong>' . esc_html(number_format_i18n(ceil($top_percent), 0)) . '%</strong>'
        . ' of H 1B visa employers in '
        . esc_html((int) $latest_year)
        . ', based on its share of total approved petitions.</span>'
        . '<span class="h1b-line">With over '
        . '<strong>' . esc_html(number_format_i18n($approved_count, 0)) . '</strong>'
        . ' approvals, '
        . '<strong>' . esc_html($employer_name) . '</strong>'
        . ' accounted for approximately '
        . '<strong>' . esc_html(number_format_i18n($share_pct, 1)) . '%</strong>'
        . ' of all approved H 1B visas nationwide, placing it firmly within '
        . esc_html($volume_band_label)
        . '.</span>';

      $summary_html = '<p class="h1b-employer-context">' . $sentence . '</p>';
    }
  }
}

if ($summary_html) {
  echo $summary_html;
}


    if ($stats_query->have_posts()) {
        
      echo '<div class="h1bi-desktop-only">';
      echo '<div class="h1bi-table-wrap">';
      echo '<table class="h1bi-table">';
      echo '<thead><tr>';
      echo '<th>Year</th>';
    echo '<th>Initial<br><span class="th-sub">Approval</span></th>';
    echo '<th>Initial<br><span class="th-sub">Denial</span></th>';

    echo '<th>Continuing<br><span class="th-sub">Approval</span></th>';
    echo '<th>Continuing<br><span class="th-sub">Denial</span></th>';

    echo '<th>Total<br><span class="th-sub">Approval</span></th>';
    echo '<th>Total<br><span class="th-sub">Denial</span></th>';

    echo '<th>Approval<br><span class="th-sub">Rate %</span></th>';
    echo '<th>Denial<br><span class="th-sub">Rate %</span></th>';

      echo '</tr></thead>';
      echo '<tbody>';
     

    while ($stats_query->have_posts()) {
    $stats_query->the_post();

    $year = (int) get_field('fiscal_year');
    $row  = $build_usics_row(get_the_ID());

    echo '<tr>';
    echo '<td class="year">' . esc_html($year) . '</td>';

    echo '<td class="num" data-label="Initial Approval">' . esc_html(number_format_i18n($row['ia'])) . '</td>';
    echo '<td class="num" data-label="Initial Denial">' . esc_html(number_format_i18n($row['id'])) . '</td>';
    echo '<td class="num" data-label="Continuing Approval">' . esc_html(number_format_i18n($row['ca'])) . '</td>';
    echo '<td class="num" data-label="Continuing Denial">' . esc_html(number_format_i18n($row['cd'])) . '</td>';

    echo '<td class="num" data-label="Total Approval">' . esc_html(number_format_i18n($row['ta'])) . '</td>';
    echo '<td class="num" data-label="Total Denial">' . esc_html(number_format_i18n($row['td'])) . '</td>';

    echo '<td class="num approval" data-label="Approval rate %">' . ($row['ar'] === null ? '' : esc_html(rtrim(rtrim(number_format((float) $row['ar'], 2), '0'), '.')) . '%') . '</td>';
    echo '<td class="num denial" data-label="Denial rate %">' . ($row['dr'] === null ? '' : esc_html(rtrim(rtrim(number_format((float) $row['dr'], 2), '0'), '.')) . '%') . '</td>';

  echo '</tr>';
}

echo '</tbody></table>';
echo '</div>';
echo '</div>';

$stats_query->rewind_posts();

    
    $years_mobile = [];

    if (!empty($stats_query->posts)) {
    foreach ($stats_query->posts as $p) {
    $y = (int) get_field('fiscal_year', $p->ID);
    $row = $build_usics_row($p->ID);

    $years_mobile[$y] = [
      'ia' => $row['ia'],
      'id' => $row['id'],
      'ca' => $row['ca'],
      'cd' => $row['cd'],
      'ta' => $row['ta'],
      'td' => $row['td'],
      'ar' => $row['ar'],
      'dr' => $row['dr'],
    ];
  }
}


$years_sorted = array_keys($years_mobile);
rsort($years_sorted);

$latest_year_for_open = $years_sorted[0] ?? null;
$visible_count = 5;

echo '<div class="h1bi-mobile-only">';
echo '<div class="h1bi-year-accordion">';

$did_open_older_container = false;

for ($i = 0; $i < count($years_sorted); $i++) {
  $year = $years_sorted[$i];
  $d = $years_mobile[$year];

  if ($i === $visible_count) {
    $did_open_older_container = true;
    echo '<div id="h1bi-older-years" class="h1bi-years-older is-collapsed">';
  }

  $is_open = ($year === $latest_year_for_open && $i < $visible_count) ? ' open' : '';

    $mini_approved = number_format_i18n((int) $d['ta']);
    $mini_ar = ($d['ar'] === null) ? '' : rtrim(rtrim(number_format((float) $d['ar'], 2), '0'), '.') . '%';

  echo '<details class="h1bi-year"' . $is_open . ' data-year="' . esc_attr($year) . '">';
  echo '<summary class="h1bi-year-summary">';
  echo '<span class="h1bi-year-label">' . esc_html($year) . '</span>';
  echo '<span class="h1bi-year-caret" aria-hidden="true">▾</span>';
  echo '</summary>';

  echo '<div class="h1bi-year-body">';
  echo '<div class="h1bi-table-wrap">';
  echo '<table class="h1bi-table"><tbody>';

    echo '<tr><td>Initial Approval</td><td class="num" data-label="Initial Approval">' . esc_html(number_format_i18n((int) $d['ia'])) . '</td></tr>';
    echo '<tr><td>Initial Denial</td><td class="num" data-label="Initial Denial">' . esc_html(number_format_i18n((int) $d['id'])) . '</td></tr>';
    echo '<tr><td>Continuing Approval</td><td class="num" data-label="Continuing Approval">' . esc_html(number_format_i18n((int) $d['ca'])) . '</td></tr>';
    echo '<tr><td>Continuing Denial</td><td class="num" data-label="Continuing Denial">' . esc_html(number_format_i18n((int) $d['cd'])) . '</td></tr>';

    echo '<tr><td>Total Approval</td><td class="num" data-label="Total Approval">' . esc_html(number_format_i18n((int) $d['ta'])) . '</td></tr>';
    echo '<tr><td>Total Denial</td><td class="num" data-label="Total Denial">' . esc_html(number_format_i18n((int) $d['td'])) . '</td></tr>';

    echo '<tr><td>Approval rate %</td><td class="num approval" data-label="Approval rate %">' . ($d['ar'] === null ? '' : esc_html(rtrim(rtrim(number_format((float) $d['ar'], 2), '0'), '.')) . '%') . '</td></tr>';
    echo '<tr><td>Denial rate %</td><td class="num denial" data-label="Denial rate %">' . ($d['dr'] === null ? '' : esc_html(rtrim(rtrim(number_format((float) $d['dr'], 2), '0'), '.')) . '%') . '</td></tr>';

  echo '</tbody></table>';
  echo '</div>';
  echo '</div>';
  echo '</details>';
}

if ($did_open_older_container) {
  echo '</div>'; // #h1bi-older-years

  echo '<button type="button" class="h1bi-show-more" id="h1biShowMore" aria-controls="h1bi-older-years" aria-expanded="false">';
  echo 'Show more years';
  echo '</button>';
}

echo '</div>'; // .h1bi-year-accordion
echo '</div>'; // .h1bi-mobile-only

      
    } else {

      echo '<p>No year stats found for this employer.</p>';
    }

    echo '</section>';
    
    wp_reset_postdata();
    
    // Build chart arrays from query posts
    
    $years = [];
    $total_approval_by_year = [];
    $total_denial_by_year = [];
    $approval_rate_by_year = [];
    $denial_rate_by_year = [];

    $total_approved = 0;
    $total_denied = 0;

    if (!empty($stats_query->posts)) {
  foreach ($stats_query->posts as $p) {
    $y = (int) get_field('fiscal_year', $p->ID);
    $row = $build_usics_row($p->ID);

    $years[] = $y;
    $total_approval_by_year[] = (int) $row['ta'];
    $total_denial_by_year[]   = (int) $row['td'];

    $approval_rate_by_year[] = $row['ar'] === null ? 0 : (float) $row['ar'];
    $denial_rate_by_year[]   = $row['dr'] === null ? 0 : (float) $row['dr'];

    $total_approved += (int) $row['ta'];
    $total_denied += (int) $row['td'];
  }
}

    $years = array_reverse($years);
    $total_approval_by_year = array_reverse($total_approval_by_year);
    $total_denial_by_year = array_reverse($total_denial_by_year);
    $approval_rate_by_year = array_reverse($approval_rate_by_year);
    $denial_rate_by_year = array_reverse($denial_rate_by_year);

    $total_cases = $total_approved + $total_denied;
    $approval_rate_total = $total_cases > 0 ? round(($total_approved / $total_cases) * 100, 2) : 0;
    $denial_rate_total   = $total_cases > 0 ? round(($total_denied / $total_cases) * 100, 2) : 0;

    $approval_rate_display = number_format($approval_rate_total, 2);


    if ($approval_rate_total >= 95) {
    $approval_sentence = ' has a near-perfect approval rate of <strong>' . esc_html($approval_rate_display) . '%</strong>.';
    } elseif ($approval_rate_total >= 85) {
    $approval_sentence = ' has a strong approval rate of <strong>' . esc_html($approval_rate_display) . '%</strong>, comfortably above typical benchmarks.';
    } elseif ($approval_rate_total >= 70) {
    $approval_sentence = ' maintains a moderate approval rate of <strong>' . esc_html($approval_rate_display) . '%</strong>.';
    } else 
    {
    $approval_sentence = ' has a relatively low approval rate of <strong>' . esc_html($approval_rate_display) . '%</strong> compared to peers.';
    }

    $denial_rate_total   = $total_cases > 0 ? round(($total_denied / $total_cases) * 100, 2) : 0;

    $employer_name = get_the_title($employer_id);
    $selected_year = !empty($years) ? max($years) : '';

  if (!empty($years)) {

  $n = count($years);

  // Arrays are in ascending order in your code (because you reversed them)
  $latest_idx  = $n - 1;
  $latest_year = (int) $years[$latest_idx];

  $latest_approved = (int) ($total_approval_by_year[$latest_idx] ?? 0);
  $latest_denied   = (int) ($total_denial_by_year[$latest_idx] ?? 0);

  $latest_ar = (float) ($approval_rate_by_year[$latest_idx] ?? 0);
  $latest_dr = (float) ($denial_rate_by_year[$latest_idx] ?? 0);

  // Build previous 3 years window (exclude latest year)
  $start_idx = max(0, $latest_idx - 3);
  $end_idx   = max(0, $latest_idx - 1);

  $sum_a = 0;
  $sum_d = 0;
  $cnt   = 0;

  for ($i = $start_idx; $i <= $end_idx; $i++) {
    if (!isset($total_approval_by_year[$i]) || !isset($total_denial_by_year[$i])) continue;
    $sum_a += (int) $total_approval_by_year[$i];
    $sum_d += (int) $total_denial_by_year[$i];
    $cnt++;
  }

  $avg_a = $cnt > 0 ? (int) round($sum_a / $cnt) : 0;
  $avg_d = $cnt > 0 ? (int) round($sum_d / $cnt) : 0;

  $delta_a_pct = ($avg_a > 0) ? round((($latest_approved - $avg_a) / $avg_a) * 100, 1) : null;
  $delta_d_pct = ($avg_d > 0) ? round((($latest_denied - $avg_d) / $avg_d) * 100, 1) : null;

  $label = 'has an approval rate';
  if ($latest_ar >= 95) {
    $label = 'has a near perfect approval rate';
  } elseif ($latest_ar >= 85) {
    $label = 'has a strong approval rate';
  } elseif ($latest_ar >= 70) {
    $label = 'has a moderate approval rate';
  } else {
    $label = 'has a lower approval rate';
  }

  echo '<section class="employer-charts">';

  echo '<h2>Approvals vs Denials</h2>';

  echo '<p class="h1b-approval-commentary" style="margin:0.5rem 0 1.25rem; font-size:15px;">';

  echo 'In <strong>' . esc_html($latest_year) . '</strong>, '
     . '<strong>' . esc_html($employer_name) . '</strong> recorded '
     . '<strong>' . esc_html(number_format_i18n($latest_approved)) . '</strong> approvals and '
     . '<strong>' . esc_html(number_format_i18n($latest_denied)) . '</strong> denials. ';

  if ($cnt > 0) {
    echo 'Compared with the previous <strong>' . esc_html($cnt) . '</strong> year average of '
       . '<strong>' . esc_html(number_format_i18n($avg_a)) . '</strong> approvals and '
       . '<strong>' . esc_html(number_format_i18n($avg_d)) . '</strong> denials, ';

    if ($delta_a_pct !== null) {
      echo 'approvals are ' . esc_html($delta_a_pct) . '% ' . ($delta_a_pct >= 0 ? 'higher' : 'lower') . ', ';
    }
  }
  echo '</p>';

  echo '<div style="max-width: 900px;"><canvas id="h1biComboChart" height="140"></canvas></div>';

  echo '<h2 style="margin-top: 2rem;">Approval % vs Denial %</h2>';

  echo '<p style="margin:0.5rem 0 1.25rem; font-size:15px;">';
  echo '<strong>' . esc_html($employer_name) . '</strong> ' . esc_html($label) . ' of '
     . '<strong>' . esc_html(number_format($latest_ar, 2)) . '%</strong>'
     . ', with denials at <strong>' . esc_html(number_format($latest_dr, 2)) . '%</strong> in <strong>' . esc_html($latest_year) . '</strong>.';
  echo '</p>';

  echo '<div style="max-width: 900px;"><canvas id="h1biRatesChart" height="120"></canvas></div>';

  echo '</section>';
}

?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const allYears = Array.from(document.querySelectorAll('.h1bi-year'));
  allYears.forEach(d => {
    d.addEventListener('toggle', function () {
      if (!d.open) return;
      allYears.forEach(other => {
        if (other !== d) other.removeAttribute('open');
      });
    });
  });

  const btn = document.getElementById('h1biShowMore');
  const older = document.getElementById('h1bi-older-years');
  if (btn && older) {
    btn.addEventListener('click', function () {
      const isCollapsed = older.classList.contains('is-collapsed');
      older.classList.toggle('is-collapsed');
      btn.setAttribute('aria-expanded', isCollapsed ? 'true' : 'false');
      btn.textContent = isCollapsed ? 'Show fewer years' : 'Show more years';
    });
  }

  if (typeof Chart === 'undefined') return;

  const years = <?php echo json_encode($years); ?>;
  const approvedSeries = <?php echo json_encode($total_approval_by_year); ?>;
  const deniedSeries = <?php echo json_encode($total_denial_by_year); ?>;

  const approvalRateSeries = <?php echo json_encode($approval_rate_by_year); ?>;
  const denialRateSeries = <?php echo json_encode($denial_rate_by_year); ?>;

  const comboEl = document.getElementById('h1biComboChart');
  if (comboEl) {
    const maxDenied = deniedSeries.length ? Math.max(...deniedSeries) : 0;
    const suggestedMaxDenied = maxDenied <= 3 ? 5 : Math.ceil(maxDenied * 1.2);
    const stepDenied = maxDenied <= 10 ? 1 : (maxDenied <= 50 ? 5 : 10);

    new Chart(comboEl, {
      data: {
        labels: years,
        datasets: [
          { type: "bar", label: "Total Approval", data: approvedSeries, yAxisID: "yApproved" },
          { type: "line", label: "Total Denial", data: deniedSeries, yAxisID: "yDenied", tension: 0.3, pointRadius: 4 }
        ]
      },
      options: {
        responsive: true,
        plugins: { legend: { position: "top" } },
        scales: {
          yApproved: { beginAtZero: true, position: "left" },
          yDenied: {
            beginAtZero: true,
            position: "right",
            grid: { drawOnChartArea: false },
            suggestedMax: suggestedMaxDenied,
            ticks: { stepSize: stepDenied, precision: 0 }
          }
        }
      }
    });
  }

  const ratesEl = document.getElementById('h1biRatesChart');
  if (ratesEl) {
    const maxDenialRate = denialRateSeries.length ? Math.max(...denialRateSeries) : 0;
    const maxDenialAxis =
      maxDenialRate <= 0.2 ? 0.5 :
      maxDenialRate <= 1 ? 1 :
      maxDenialRate <= 2 ? 2 :
      Math.ceil(maxDenialRate * 1.2);

    const stepDenialAxis = maxDenialAxis <= 1 ? 0.1 : (maxDenialAxis <= 2 ? 0.2 : 0.5);

    new Chart(ratesEl, {
      data: {
        labels: years,
        datasets: [
          { type: "bar", label: "Approval %", data: approvalRateSeries, yAxisID: "yApproval" },
          { type: "line", label: "Denial %", data: denialRateSeries, yAxisID: "yDenial", tension: 0.3, pointRadius: 4, pointHoverRadius: 6 }
        ]
      },
      options: {
        responsive: true,
        plugins: { legend: { position: "top" } },
        scales: {
          yApproval: { beginAtZero: true, position: "left", min: 0, max: 100, ticks: { callback: v => v + "%" } },
          yDenial: { beginAtZero: true, position: "right", min: 0, max: maxDenialAxis, grid: { drawOnChartArea: false }, ticks: { stepSize: stepDenialAxis, callback: v => v + "%" } }
        }
      }
    });
  }
});
</script>

<?php
    echo '</article>';
    echo '</main>';

  endwhile;
endif;

get_footer();
