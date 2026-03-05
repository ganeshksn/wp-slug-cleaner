/**
 * Batched slug cleaner – processes posts in small batches.
 * Trigger by visiting any admin page with ?clean_slugs=1
 * (e.g., https://yoursite.com/wp-admin/?clean_slugs=1)
 */
/**
 * Ultra‑safe batched slug cleaner – logs errors, auto‑restarts.
 * Trigger: ?clean_slugs=1 in admin area.
 */
add_action('admin_init', function() {
    if ( ! current_user_can('administrator') || ! isset($_GET['clean_slugs']) ) {
        return;
    }

    global $wpdb;

    // Settings
    $batch_size = 50;                           // Very small batch – safe for weak servers
    $delay = 3;                                 // Seconds between batches
    $transient_key = 'slug_cleaner_offset';
    $log_file = WP_CONTENT_DIR . '/slug-cleaner.log'; // Log file in /wp-content/

    // Enable error logging
    ini_set('log_errors', 1);
    ini_set('error_log', $log_file);

    $offset = (int) get_transient($transient_key) ?: 0;

    // Get total candidates (posts with numeric suffix in slug)
    $total_candidates = $wpdb->get_var("
        SELECT COUNT(ID)
        FROM {$wpdb->posts}
        WHERE post_name REGEXP '-[0-9]+$'
    ");

    // Fetch a batch
    $posts = $wpdb->get_results($wpdb->prepare("
        SELECT ID, post_title, post_name
        FROM {$wpdb->posts}
        WHERE post_name REGEXP '-[0-9]+$'
        ORDER BY ID ASC
        LIMIT %d OFFSET %d
    ", $batch_size, $offset));

    if ( empty($posts) ) {
        delete_transient($transient_key);
        echo '<div class="notice notice-success"><p>✅ All candidate posts processed. Remove this code now.</p></div>';
        error_log('Slug cleaner completed successfully.');
        return;
    }

    $updated = 0;
    foreach ( $posts as $post ) {
        // Skip if post doesn't exist (shouldn't happen)
        if ( ! $post || ! isset($post->ID) ) {
            error_log("Invalid post object in batch at offset $offset");
            continue;
        }

        $title = $post->post_title;
        $slug  = $post->post_name;
        $new_slug = $slug;

        // Apply cleaning logic
        if ( preg_match('/\d/', $title) ) {
            $base_slug = sanitize_title($title);
            if ( strpos($slug, $base_slug) === 0 ) {
                $extra = substr($slug, strlen($base_slug));
                while ( preg_match('/^\-(\d+)(.*)$/', $extra, $matches) ) {
                    $extra = $matches[2];
                }
                $new_slug = $base_slug . $extra;
            }
        } else {
            $new_slug = remove_all_numeric_suffixes($slug);
        }

        // Safety checks
        if ( empty($new_slug) ) {
            error_log("Empty new slug for post ID {$post->ID} – original slug: $slug");
            continue;
        }
        if ( strlen($new_slug) > 200 ) {
            error_log("New slug too long for post ID {$post->ID}: $new_slug");
            continue;
        }

        if ( $new_slug !== $slug ) {
            $result = $wpdb->update(
                $wpdb->posts,
                [ 'post_name' => $new_slug ],
                [ 'ID' => $post->ID ],
                [ '%s' ],
                [ '%d' ]
            );
            if ( $result === false ) {
                error_log("Database error updating post ID {$post->ID}: " . $wpdb->last_error);
            } else {
                $updated++;
            }
        }
    }

    // Update offset
    $new_offset = $offset + $batch_size;
    set_transient($transient_key, $new_offset, HOUR_IN_SECONDS);

    // Progress display
    $processed = min($new_offset, $total_candidates);
    $percent = $total_candidates ? round(($processed / $total_candidates) * 100) : 100;
    $next_url = add_query_arg('clean_slugs', '1');

    echo '<div class="notice notice-info">';
    echo "<p>⏳ Processed {$processed} of {$total_candidates} candidate posts ({$percent}%). Updated {$updated} slugs in this batch.</p>";
    echo "<p>Next batch in {$delay} seconds... <a href='{$next_url}'>Click here if not redirected</a></p>";
    echo '</div>';

    // Auto‑refresh
    echo "<meta http-equiv='refresh' content='{$delay};url={$next_url}'>";
    echo "<script>setTimeout(function(){ window.location.href = '{$next_url}'; }, " . ($delay * 1000) . ");</script>";
});

/**
 * Recursively remove all trailing hyphen+number patterns.
 */
function remove_all_numeric_suffixes($str) {
    while ( preg_match('/\-(\d+)$/', $str, $matches) ) {
        $str = preg_replace('/\-(\d+)$/', '', $str);
    }
    return $str;
}
