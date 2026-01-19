<?php
if (!defined('ABSPATH')) exit;
get_header();

$term = get_queried_object();
?>

<main class="site-main">
  <section class="h1bi_term_wrap">
    <header class="h1bi_term_head">
      <h1><?php echo esc_html($term->name); ?></h1>
      <?php if (!empty($term->description)): ?>
        <p><?php echo esc_html($term->description); ?></p>
      <?php endif; ?>
    </header>

    <div class="h1bi_term_body">
      <?php if (have_posts()): ?>
        <?php while (have_posts()): the_post(); ?>
          <article class="h1bi_employer_row">
            <h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
          </article>
        <?php endwhile; ?>

        <?php the_posts_pagination(); ?>
      <?php else: ?>
        <p>No employers found in this industry.</p>
      <?php endif; ?>
    </div>
  </section>
</main>

<?php get_footer(); ?>
