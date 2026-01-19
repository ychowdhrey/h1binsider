<?php
/**
 * Page template for Industry index
 * Assign this template to the page with slug: industry
 */
if (!defined('ABSPATH')) exit;
get_header();
?>
<main class="site-main">
  <section class="h1bi_industry_wrap">
        <?php
      $terms = get_terms([
        'taxonomy' => 'industry',
        'hide_empty' => false,
      ]);

      $year = (int) date('Y') - 1;

      /* --- Aggregate industry stats for header insight --- */
      $total_approvals = 0;
      $industry_stats = [];

      foreach ($terms as $t) {
        $count = (int) get_term_meta((int)$t->term_id, 'h1bi_approvals_' . $year, true);
        $total_approvals += $count;

        $industry_stats[] = [
          'name'  => $t->name,
          'count' => $count,
        ];
      }

      usort($industry_stats, function ($a, $b) {
        return $b['count'] <=> $a['count'];
      });

      $top3 = array_slice($industry_stats, 0, 3);
      $top3_total = array_sum(array_column($top3, 'count'));
      $top3_percent = $total_approvals > 0 ? round(($top3_total / $total_approvals) * 100) : 0;

      $top3_names = array_values(array_filter(array_column($top3, 'name')));
      $top3_names_text = !empty($top3_names) ? implode(', ', $top3_names) : '';
    ?>
   <header class="h1bi_industry_toolbar">
  <h1><?php echo esc_html(get_the_title()); ?></h1>
  <p>H-1B employers are classified across 20 industries to analyze approval volumes, employer participation, and emerging hiring trends.</p>

  <?php if (!empty($terms)): ?>
    <?php
      $total_approvals = 0;
      $industry_stats  = [];

      foreach ($terms as $t) {
        $count = (int) get_term_meta((int)$t->term_id, 'h1bi_approvals_' . $year, true);
        $total_approvals += $count;

        if ($count > 0) {
          $industry_stats[] = [
            'name'  => $t->name,
            'count' => $count,
          ];
        }
      }

      usort($industry_stats, function ($a, $b) {
        return $b['count'] <=> $a['count'];
      });

      $top3 = array_slice($industry_stats, 0, 3);
      $top3_total = array_sum(array_column($top3, 'count'));
      $top3_percent = $total_approvals > 0 ? round(($top3_total / $total_approvals) * 100) : 0;

      $top3_names = array_column($top3, 'name');
      $top3_names_text = !empty($top3_names) ? implode(', ', $top3_names) : '';
    ?>

    <?php if ($total_approvals > 0 && $top3_percent > 0 && $top3_names_text): ?>
      <p class="h1bi_industry_insight">
        In <?php echo (int)$year; ?>, <?php echo esc_html($top3_names_text); ?> accounted for
        <strong><?php echo (int)$top3_percent; ?>%</strong> of all H-1B approvals.
      </p>
    <?php else: ?>
      <p class="h1bi_industry_insight">
        Showing industry totals for <?php echo (int)$year; ?>. Data may be limited for some industries.
      </p>
    <?php endif; ?>

  <?php endif; ?>
</header>
    <div class="h1bi_industry_grid">
      <?php
      $terms = get_terms([
        'taxonomy' => 'industry',
        'hide_empty' => false,
      ]);

      $year = (int) date('Y') - 1;

      foreach ($terms as $t):
        $link = get_term_link($t);
        if (is_wp_error($link)) continue;
        $icon = trim( get_term_meta((int) $t->term_id, 'industry_symbol', true) );
      ?>
        <article class="h1bi_industry_card" id="h1bi_industry_<?php echo (int) $t->term_id; ?>">

          <header class="h1bi_industry_head">
            <div class="h1bi_industry_icon" aria-hidden="true"><?php echo $icon; ?></div>

            <div class="h1bi_industry_titles">
              <h3 class="h1bi_industry_name">
                <a class="h1bi_industry_link" href="<?php echo esc_url($link); ?>">
                  <?php echo esc_html($t->name); ?>
                </a>
              </h3>
            </div>
          </header>

          <section class="h1bi_industry_metrics" aria-label="Industry metrics">
        
        <?php
        $approvals = (int) get_term_meta((int) $t->term_id, 'h1bi_approvals_' . $year, true);
        $employers = (int) get_term_meta((int) $t->term_id, 'h1bi_employers_' . $year, true);
    ?>

  <div class="h1bi_metric">
  <div class="h1bi_metric_value h1bi_metric_approvals">
    <?php echo esc_html(number_format_i18n($approvals)); ?>
  </div>
  <div class="h1bi_metric_label">
    Approvals <?php echo (int) $year; ?>
  </div>
    </div>

    <div class="h1bi_metric">
  <div class="h1bi_metric_value h1bi_metric_employers">
    <?php echo esc_html(number_format_i18n($employers)); ?>
  </div>
  <div class="h1bi_metric_label">
    Employers
  </div>
    </div>
    </section>

        <?php
        $top_employers = h1bi_get_top_employers_by_industry((int) $t->term_id, (int) $year, 3);

        if (!empty($top_employers)) : ?>
        <footer class="h1bi_industry_footer">

        <div class="sr-only">
        Top H-1B sponsoring employers in the <?php echo esc_html($t->name); ?> industry for <?php echo (int) $year; ?>
        </div>

        <div class="h1bi_industry_top_label">Top Employers</div>

        <div class="h1bi_industry_top_list">
        <?php foreach ($top_employers as $e): ?>
        <a class="h1bi_industry_top_item" href="<?php echo esc_url($e['link']); ?>">
          <?php echo esc_html($e['name']); ?>
        </a>
        <?php endforeach; ?>
        </div>

  </footer>
<?php endif; ?>


        </article>
      <?php endforeach; ?>
    </div>

  </section>
</main>

<?php get_footer(); ?>
