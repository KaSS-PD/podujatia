<?php
/**
 * Single event page template — served via template_include filter.
 * Replaces the theme's single.php for kss_event CPT.
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="kss-single-event-wrap">
    <?php while ( have_posts() ) : the_post(); ?>
        <?php the_content(); ?>
    <?php endwhile; ?>
</div>
<?php
get_footer();
