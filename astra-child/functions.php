<?php
if (!defined('ABSPATH')) { exit; }
add_action('wp_enqueue_scripts', function () {
  wp_enqueue_style(
    'astra-child-style',
    get_stylesheet_uri(),
    array('astra-theme-css'),
    '1.0'
  );
}, 15);

add_filter('acf/prepare_field/name=total_approval', function ($field) {
  $field['readonly'] = 1;
  return $field;
});

add_filter('acf/prepare_field/name=total_denial', function ($field) {
  $field['readonly'] = 1;
  return $field;
});

add_filter('acf/prepare_field/name=approval_rate', function ($field) {
  $field['readonly'] = 1;
  return $field;
});

add_filter('acf/prepare_field/name=denial_rate', function($field){
  $field['readonly'] = 1;
  return $field;
});

add_action('acf/save_post', function ($post_id) {
  if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) return;
  if (get_post_type($post_id) !== 'employer-year-stat') return;

  $ia = (int) (get_field('initial_approval', $post_id) ?: 0);
  $id = (int) (get_field('initial_denial', $post_id) ?: 0);
  $ca = (int) (get_field('continuing_approval', $post_id) ?: 0);
  $cd = (int) (get_field('continuing_denial', $post_id) ?: 0);

  $total_approval = $ia + $ca;
  $total_denial   = $id + $cd;
  $total_cases    = $total_approval + $total_denial;

  $approval_rate = $total_cases > 0
    ? round(($total_approval / $total_cases) * 100, 2)
    : 0;

  $denial_rate = $total_cases > 0
    ? round(($total_denial / $total_cases) * 100, 2)
    : 0;

  update_field('total_approval', $total_approval, $post_id);
  update_field('total_denial', $total_denial, $post_id);
  update_field('approval_rate', $approval_rate, $post_id);
  update_field('denial_rate', $denial_rate, $post_id);

}, 20);

add_action('acf/save_post', function($post_id) {
  static $running = false;
  if ($running) return;

  if (!is_numeric($post_id)) return;
  if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) return;
  if (get_post_type($post_id) !== 'employer') return;

  $name = get_field('employer_name', $post_id);
  if (!$name) $name = get_post_meta($post_id, 'employer_name', true);

  $name = is_string($name) ? trim($name) : '';
  if ($name === '') return;

  if (get_the_title($post_id) === $name) return;

  $running = true;

  wp_update_post([
    'ID'         => (int) $post_id,
    'post_title' => wp_strip_all_tags($name),
    'post_name'  => sanitize_title($name),
  ]);

  $running = false;
}, 20);

/* ===== Employer: title placeholder ===== */

add_filter('enter_title_here', function($title, $post){
  if ($post && $post->post_type === 'employer') {
    return 'Auto generated from Employer Name';
  }
  return $title;
}, 10, 2);

function eys_set_employer_year_title($post_id) {
  static $running = false;
  if ($running) return;

  if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) return;
  if (get_post_type($post_id) !== 'employer-year-stat') return;

  $employer = get_field('employer_ref', $post_id);
  $year     = get_field('fiscal_year', $post_id);

  if (!$employer || !$year) return;

  $running = true;

  if (is_numeric($employer)) {
    $employer = get_post((int) $employer);
  } elseif (is_array($employer) && isset($employer['ID'])) {
    $employer = get_post((int) $employer['ID']);
  }

  if (!$employer instanceof WP_Post) {
    $running = false;
    return;
  }

  $title = $employer->post_title . ' – ' . $year;

  remove_action('acf/save_post', 'eys_set_employer_year_title', 30);

  wp_update_post([
    'ID'         => (int) $post_id,
    'post_title' => $title,
    'post_name'  => sanitize_title($title),
  ]);

  add_action('acf/save_post', 'eys_set_employer_year_title', 30);

  $running = false;
}

add_action('acf/save_post', 'eys_set_employer_year_title', 30);

add_action('wp_enqueue_scripts', function () {
  // Chart.js from CDN
  wp_register_script(
    'chartjs',
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    [],
    '4.4.1',
    true
  );
});

add_filter('template_include', function ($template) {
  if (is_singular('employer')) {
    $child_template = get_stylesheet_directory() . '/single-employer.php';
    if (file_exists($child_template)) {
      return $child_template;
    }
  }
  return $template;
});

add_action('init', function () {
  remove_post_type_support('employer-year-stat', 'editor');
});

add_action('admin_head', function () {
  echo '<style>
    body.post-type-employer-year-stat #titlediv,
    body.post-type-employer-year-stat #titlewrap {
      display: none !important;
    }
  </style>';
});

add_action('wp_head', function () {
  echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
}, 0);

add_action('admin_init', function () {
  remove_meta_box('industrydiv', 'employer', 'side');
});

// Add Industries column to Employers admin list
add_filter('manage_employer_posts_columns', function($columns) {
  // Remove existing Industries column if it exists to prevent duplicates
  if (isset($columns['taxonomy-industry'])) {
    unset($columns['taxonomy-industry']);
  }

  // Insert Industries column after the title
  $new_columns = array();
  foreach ($columns as $key => $value) {
    $new_columns[$key] = $value;
    if ($key === 'title') {
      $new_columns['industries'] = 'Industries';
    }
  }
  return $new_columns;
});

// Populate Industries column content
add_action('manage_employer_posts_custom_column', function($column_name, $post_id) {
  if ($column_name === 'industries') {
    $terms = get_the_terms($post_id, 'industry');
    if (!empty($terms) && !is_wp_error($terms)) {
      $term_links = array();
      foreach ($terms as $term) {
        $term_links[] = sprintf(
          '<a href="%s">%s</a>',
          esc_url(admin_url('edit.php?post_type=employer&industry=' . $term->slug)),
          esc_html($term->name)
        );
      }
      echo implode(', ', $term_links);
    } else {
      echo '—';
    }
  }
}, 10, 2);

// Make Industries column sortable
add_filter('manage_edit-employer_sortable_columns', function($columns) {
  $columns['industries'] = 'industries';
  return $columns;
});

if (!function_exists('h1bi_get_term_int_meta')) {
  function h1bi_get_term_int_meta($term_id, $key) {
    $v = get_term_meta((int) $term_id, $key, true);
    return is_numeric($v) ? (int) $v : 0;
  }
}

if (!function_exists('h1bi_industry_index_shortcode')) {
  function h1bi_industry_index_shortcode($atts) {
    $atts = shortcode_atts(
      array(
        'year' => (int) date('Y') -1,
        'limit' => 100,
        'hide_zero' => 1
      ),
      $atts,
      'h1bi_industry_index'
    );

    $year = (int) $atts['year'];
    $limit = (int) $atts['limit'];
    $hide_zero = (int) $atts['hide_zero'];

    $terms = get_terms(array(
      'taxonomy' => 'industry',
      'hide_empty' => false,
      'number' => $limit
    ));

    if (is_wp_error($terms) || empty($terms)) {
      return '<div class="h1bi-empty">No industries found.</div>';
    }

    $rows = array();

    foreach ($terms as $t_obj) {
      $t = (array) $t_obj;
      $term_id = (int) $t['term_id'];

      $approvals = h1bi_get_term_int_meta($term_id, 'h1bi_approvals_' . $year);
      $employers = h1bi_get_term_int_meta($term_id, 'h1bi_employers_' . $year);

      if ($hide_zero === 1 && $approvals === 0 && $employers === 0) {
        continue;
      }

      $rows[] = array(
        'name' => (string) $t['name'],
        'link' => get_term_link($t_obj),
        'approvals' => $approvals,
        'employers' => $employers
      );
    }

    usort($rows, function($a, $b) {
      if ($a['approvals'] === $b['approvals']) {
        return $b['employers'] <=> $a['employers'];
      }
      return $b['approvals'] <=> $a['approvals'];
    });

    $out = '';
    $out .= '<div class="h1bi-industry-index">';
    $out .= '<div class="h1bi-industry-head">';
    $out .= '<h1>Industries</h1>';
    $out .= '<p>Sorted by approvals in ' . esc_html((string) $year) . '</p>';
    $out .= '</div>';

    $out .= '<div class="h1bi-industry-grid">';

    foreach ($rows as $r) {
      $out .= '<a class="h1bi-industry-card" href="' . esc_url($r['link']) . '">';
      $out .= '<div class="h1bi-industry-name">' . esc_html($r['name']) . '</div>';

      $out .= '<div class="h1bi-industry-metrics">';
      $out .= '<div class="h1bi-metric">';
      $out .= '<div class="h1bi-metric-label">Approvals ' . esc_html((string) $year) . '</div>';
      $out .= '<div class="h1bi-metric-value">' . esc_html(number_format_i18n($r['approvals'])) . '</div>';
      $out .= '</div>';

      $out .= '<div class="h1bi-metric">';
      $out .= '<div class="h1bi-metric-label">Employers</div>';
      $out .= '<div class="h1bi-metric-value">' . esc_html(number_format_i18n($r['employers'])) . '</div>';
      $out .= '</div>';
      $out .= '</div>';

      $out .= '</a>';
    }

    $out .= '</div>';
    $out .= '</div>';

    return $out;
  }
}

if (!shortcode_exists('h1bi_industry_index')) {
  add_shortcode('h1bi_industry_index', 'h1bi_industry_index_shortcode');
}

if (!function_exists('h1bi_get_top_employers_by_industry')) {
  function h1bi_get_top_employers_by_industry($term_id, $year, $limit = 3) {
    $term_id = (int) $term_id;
    $year    = (int) $year;
    $limit   = (int) $limit;

    if ($term_id <= 0 || $limit <= 0) return [];

    $q = new WP_Query([
      'post_type'           => 'employer',
      'post_status'         => 'publish',
      'posts_per_page'      => $limit,
      'no_found_rows'       => true,
      'ignore_sticky_posts' => true,
      'orderby'             => 'date',
      'order'               => 'DESC',
      'tax_query'           => [
        [
          'taxonomy' => 'industry',
          'field'    => 'term_id',
          'terms'    => $term_id,
        ]
      ],
    ]);

    if (empty($q->posts)) {
      wp_reset_postdata();
      return [];
    }

    $out = [];
    foreach ($q->posts as $p) {
      $out[] = [
        'name' => get_the_title($p),
        'link' => get_permalink($p),
      ];
    }

    wp_reset_postdata();
    return $out;
  }
}

if (!function_exists('h1bi_rebuild_industry_term_totals')) {
  function h1bi_rebuild_industry_term_totals($year) {
    $year = (int) $year;
    if ($year <= 0) return;

    $terms = get_terms([
      'taxonomy' => 'industry',
      'hide_empty' => false,
      'fields' => 'ids',
    ]);

    if (is_wp_error($terms) || empty($terms)) return;

    foreach ($terms as $term_id) {
      update_term_meta((int) $term_id, 'h1bi_approvals_' . $year, 0);
      update_term_meta((int) $term_id, 'h1bi_employers_' . $year, 0);
    }

    $stats = get_posts([
      'post_type'      => 'employer-year-stat',
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'fields'         => 'ids',
      'meta_query'     => [
        [
          'key'     => 'fiscal_year',
          'value'   => $year,
          'compare' => '=',
        ],
      ],
    ]);

    if (empty($stats)) return;

    $sum_by_term = [];
    $employers_by_term = [];

    foreach ($stats as $stat_id) {
      $employer_ref = get_field('employer_ref', $stat_id);
      $total_approval = (int) (get_field('total_approval', $stat_id) ?: 0);

      if (is_array($employer_ref) && isset($employer_ref['ID'])) {
        $employer_id = (int) $employer_ref['ID'];
      } else {
        $employer_id = (int) $employer_ref;
      }

      if ($employer_id <= 0) continue;

      $term_ids = wp_get_post_terms($employer_id, 'industry', ['fields' => 'ids']);
      if (is_wp_error($term_ids) || empty($term_ids)) continue;

      $term_id = (int) $term_ids[0];

      if (!isset($sum_by_term[$term_id])) $sum_by_term[$term_id] = 0;
      $sum_by_term[$term_id] += $total_approval;

      if (!isset($employers_by_term[$term_id])) $employers_by_term[$term_id] = [];
      $employers_by_term[$term_id][$employer_id] = true;
    }

    foreach ($sum_by_term as $term_id => $sum) {
      update_term_meta((int) $term_id, 'h1bi_approvals_' . $year, (int) $sum);
    }

    foreach ($employers_by_term as $term_id => $employer_map) {
      update_term_meta((int) $term_id, 'h1bi_employers_' . $year, (int) count($employer_map));
    }
  }
}
add_action('init', function () {
  if (!current_user_can('manage_options')) return;
  if (!isset($_GET['rebuild_industry_totals'])) return;

  $year = isset($_GET['year'])
    ? (int) $_GET['year']
    : ((int) date('Y') - 1);

  h1bi_rebuild_industry_term_totals($year);

  wp_die('Done rebuilding industry totals for ' . (int) $year);
});
