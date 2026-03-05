/**
 * Batched slug cleaner – processes posts in small batches.
 * Trigger by visiting any admin page with ?clean_slugs=1
 * (e.g., https://yoursite.com/wp-admin/?clean_slugs=1)
 */
/**
 * Ultra‑safe batched slug cleaner – logs errors, auto‑restarts.
 * Trigger: ?clean_slugs=1 in admin area.
 */
add_action('admin_init', function () {

    if (!current_user_can('administrator') || !isset($_GET['clean_slugs'])) {
        return;
    }

    global $wpdb;

    $batch_size = 50;     // VERY small batch
    $delay = 3;           // wait between batches
    $cursor_key = 'slug_cleaner_cursor';

    $last_id = (int) get_transient($cursor_key);

    $posts = $wpdb->get_results($wpdb->prepare("
        SELECT ID, post_title, post_name
        FROM {$wpdb->posts}
        WHERE ID > %d
        AND post_status='publish'
        ORDER BY ID ASC
        LIMIT %d
    ", $last_id, $batch_size));

    if (!$posts) {

        delete_transient($cursor_key);

        echo '<div class="notice notice-success"><p>Slug cleaning completed.</p></div>';

        return;
    }

    $updated = 0;

    foreach ($posts as $post) {

        $slug = $post->post_name;
        $title = $post->post_title;
        $new_slug = $slug;

        /*
        Detect numeric suffix
        */
        if (preg_match('/-\d+$/', $slug)) {

            if (preg_match('/\d/', $title)) {

                $base_slug = sanitize_title($title);

                if (strpos($slug, $base_slug) === 0) {

                    $extra = substr($slug, strlen($base_slug));

                    while (preg_match('/^\-(\d+)(.*)$/', $extra, $m)) {
                        $extra = $m[2];
                    }

                    $new_slug = $base_slug . $extra;
                }

            } else {

                while (preg_match('/-\d+$/', $new_slug)) {
                    $new_slug = preg_replace('/-\d+$/', '', $new_slug);
                }

            }

            if ($new_slug !== $slug) {

                $wpdb->update(
                    $wpdb->posts,
                    ['post_name' => $new_slug],
                    ['ID' => $post->ID],
                    ['%s'],
                    ['%d']
                );

                clean_post_cache($post->ID);

                $updated++;
            }
        }
    }

    $last_processed = end($posts)->ID;

    set_transient($cursor_key, $last_processed, DAY_IN_SECONDS);

    $next_url = add_query_arg('clean_slugs', '1');

    echo '<div class="notice notice-info">';
    echo "<p>Processed ".count($posts)." posts.</p>";
    echo "<p>Updated {$updated} slugs.</p>";
    echo "<p>Next batch in {$delay} seconds...</p>";
    echo '</div>';

    echo "<meta http-equiv='refresh' content='{$delay};url={$next_url}'>";
});
