<?php
if (!defined('ABSPATH')) {
    exit;
}

// -------------------------------------------------------
// Sanitizers (Settings Page)
// -------------------------------------------------------
if (!function_exists('cc_toc_sanitize_hex_or_empty')) {
    function cc_toc_sanitize_hex_or_empty($v)
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '') {
            return '';
        }
        return sanitize_hex_color($v) ?: '';
    }
}

if (!function_exists('cc_toc_sanitize_int_nonneg')) {
    function cc_toc_sanitize_int_nonneg($v, $default = 0)
    {
        $n = is_numeric($v) ? (int) $v : (int) $default;
        return max(0, $n);
    }
}

if (!function_exists('cc_toc_sanitize_post_types_array')) {
    function cc_toc_sanitize_post_types_array($arr, $allowed_post_types)
    {
        $arr = is_array($arr) ? $arr : [];
        $out = [];
        foreach ($arr as $pt) {
            $pt = sanitize_key((string) $pt);
            if ($pt && isset($allowed_post_types[$pt])) {
                $out[] = $pt;
            }
        }
        $out = array_values(array_unique($out));
        return $out;
    }
}

if (!function_exists('cc_toc_sanitize_positions_array')) {
    function cc_toc_sanitize_positions_array($arr)
    {
        $arr = is_array($arr) ? $arr : [];
        $allow = ['top', 'left'];
        $out = [];
        foreach ($arr as $v) {
            $v = sanitize_key((string) $v);
            if (in_array($v, $allow, true)) {
                $out[] = $v;
            }
        }
        $out = array_values(array_unique($out));
        return $out ?: ['top'];
    }
}


function cc_toc_settings_page()
{


    $all_post_types = get_post_types(['public' => true], 'objects');

    // Whitelist: show only post, page, and all public custom post types (exclude built-in types)
    $deny = ['attachment', 'product_variation'];

    $allowed_post_types = [];
    foreach ($all_post_types as $pt => $obj) {
        if (in_array($pt, $deny, true)) {
            continue;
        }

        if (!empty($obj->_builtin)) {
            if (in_array($pt, ['post', 'page', 'product'], true)) {
                $allowed_post_types[$pt] = $obj;
            }
            continue;
        }

        $allowed_post_types[$pt] = $obj;
    }

    // ---- normalized options ----
    $positions   = cc_toc_sanitize_positions_array(get_option('cc_toc_positions', ['top']));
    $auto_insert = sanitize_key((string) get_option('cc_toc_auto_insert_mode', 'top'));
    if (!in_array($auto_insert, ['top', 'before_first_heading', 'after_first_paragraph'], true)) {
        $auto_insert = 'top';
    }

    $post_types  = cc_toc_sanitize_post_types_array(get_option('cc_toc_post_types', ['post']), $allowed_post_types);

    $scrollspy_offset      = cc_toc_sanitize_int_nonneg(get_option('cc_toc_scrollspy_offset', 100), 100);
    $scrollspy_offset      = min(2000, $scrollspy_offset);

    $scrollspy_offset_side = cc_toc_sanitize_int_nonneg(get_option('cc_toc_scrollspy_offset_side', 20), 20);
    $scrollspy_offset_side = min(50, $scrollspy_offset_side);

    $side_position = sanitize_key((string) get_option('cc_toc_side_position', 'left'));
    if (!in_array($side_position, ['left', 'right'], true)) {
        $side_position = 'left';
    }

    $handle_align = sanitize_key((string) get_option('cc_toc_handle_align', 'middle'));
    if (!in_array($handle_align, ['top', 'middle', 'bottom'], true)) {
        $handle_align = 'middle';
    }

    $min_headings = cc_toc_sanitize_int_nonneg(get_option('cc_toc_min_headings', 1), 1);
    if ($min_headings < 2) {
        $min_headings = 2;
    }
    if ($min_headings > 10) {
        $min_headings = 10;
    }

    $toc_label = (string) get_option('cc_toc_title_label', '');

    $default_state = sanitize_key((string) get_option('cc_toc_default_state', 'open'));
    if (!in_array($default_state, ['open', 'closed'], true)) {
        $default_state = 'open';
    }

    $numbering_style = sanitize_key((string) get_option('cc_toc_numbering_style', 'none'));

    $max_level = sanitize_key((string) get_option('cc_toc_max_level', 'h3'));
    if (!in_array($max_level, ['h2', 'h3', 'h4', 'h5', 'h6'], true)) {
        $max_level = 'h3';
    }

    $close_on_click_desktop = !empty(get_option('cc_toc_close_on_click_desktop', 0));

    $fix_threshold = cc_toc_sanitize_int_nonneg(get_option('cc_toc_fix_threshold', 50), 50);


    ?>
<div class="wrap cc-smart-toc">
	<h1 class="cc-smart-toc-title">
		<?php esc_html_e('Smart Table of Contents', 'cc-smart-toc'); ?>
	</h1>

<form method="post" action="options.php">
		<?php settings_fields('cc_toc_settings'); ?>
		<?php do_settings_sections('cc_toc_settings'); ?>



		<div style="padding:1rem;">

	<h2><?php esc_html_e('Basic Settings', 'cc-smart-toc'); ?></h2>
  <p><?php esc_html_e('Configure the basic settings for the table of contents.', 'cc-smart-toc'); ?></p>

			<div class="table-wrap">
				<table class="form-table" role="presentation">
					<tbody>

						<!-- Enabled Post Types -->
						<tr>
					<th scope="row">
            <?php esc_html_e('Enabled Post Types', 'cc-smart-toc'); ?>
          </th>
							<td>
								<?php

    ?>
								<?php foreach ($allowed_post_types as $pt => $obj): ?>
								<label>
									<input type="checkbox" name="cc_toc_post_types[]"
										value="<?php echo esc_attr($pt); ?>"
										<?php checked(in_array($pt, $post_types, true)); ?>>
									<?php echo esc_html($obj->labels->singular_name . ' (' . $pt . ')'); ?>
								</label><br>
								<?php endforeach; ?>
							</td>
						</tr>

						<!-- Exclude terms -->

						<?php
            $exclude_terms_raw = get_option('cc_toc_exclude_terms', []);
    $exclude_terms = is_array($exclude_terms_raw) ? array_values(array_filter(array_map('sanitize_text_field', $exclude_terms_raw))) : [];
    ?>
						<tr>
							<th scope="row">
								<?php esc_html_e('Exclude Terms', 'cc-smart-toc'); ?>
							</th>
							<td>
								<div style="max-width:600px;">
									<select name="cc_toc_exclude_terms[]" id="cc_toc_exclude_terms"
										class="cc-toc-select2-ajax" multiple="multiple"
										style="min-width:320px; max-width:600px; width:100%;"
										data-placeholder="<?php echo esc_attr__('Type to search terms…', 'cc-smart-toc'); ?>">
										<?php

        // Only output saved options; all others are loaded via AJAX search
        if (!empty($exclude_terms)) {
            foreach ($exclude_terms as $key) {
                $key = (string) $key;
                if (strpos($key, ':') === false) {
                    continue;
                }
                list($tax, $term_id) = explode(':', $key, 2);
                $tax = sanitize_key($tax);
                $term_id = (int) $term_id;

                if (!$tax || !$term_id) {
                    continue;
                }

                $term = get_term($term_id, $tax);
                if (is_wp_error($term) || !$term) {
                    continue;
                }

                echo '<option value="' . esc_attr($tax . ':' . (int) $term->term_id) . '" selected="selected">'
                    . esc_html($term->name . ' (' . $tax . ')')
                    . '</option>';
            }
        }
    ?>
									</select>

									<p class="description">
										<?php esc_html_e('Selected terms (categories/tags/custom terms) will be excluded from TOC processing.', 'cc-smart-toc'); ?>
									</p>
								</div>
							</td>
						</tr>
						<?php
          $exclude_posts_raw = get_option('cc_toc_exclude_posts', []);
    $exclude_posts = is_array($exclude_posts_raw) ? array_values(array_filter(array_map('absint', $exclude_posts_raw))) : [];
    ?>
						<tr>
							<th scope="row">
								<?php esc_html_e('Exclude Posts', 'cc-smart-toc'); ?>
							</th>
							<td>
								<div style="max-width:600px;">
									<select name="cc_toc_exclude_posts[]" id="cc_toc_exclude_posts"
										class="cc-toc-select2-posts-ajax" multiple="multiple"
										style="min-width:320px; max-width:600px; width:100%;"
										data-placeholder="<?php echo esc_attr__('Type to search posts…', 'cc-smart-toc'); ?>">
										<?php
        if (!empty($exclude_posts)) {
            foreach ($exclude_posts as $pid) {
                $p = get_post($pid);
                if (!$p) {
                    continue;
                }

                echo '<option value="' . esc_attr((string) $pid) . '" selected="selected">'
                    . esc_html($p->post_title . ' (#' . (int) $pid . ')')
                    . '</option>';
            }
        }
    ?>
									</select>

									<p class="description">
										<?php esc_html_e('Selected posts will be excluded from TOC processing.', 'cc-smart-toc'); ?>
									</p>
								</div>
							</td>
						</tr>
						<!-- Heading Levels -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Maximum Heading Depth', 'cc-smart-toc'); ?>
							</th>
							<td>
								<select name="cc_toc_max_level" id="cc_toc_max_level">
									<option value="h2" <?php selected($max_level, 'h2'); ?>>
										<?php esc_html_e('Display up to H2', 'cc-smart-toc'); ?>
									</option>

									<option value="h3" <?php selected($max_level, 'h3'); ?>>
										<?php esc_html_e('Display up to H3', 'cc-smart-toc'); ?>
									</option>

									<option value="h4" <?php selected($max_level, 'h4'); ?>>
										<?php esc_html_e('Display up to H4', 'cc-smart-toc'); ?>
									</option>

                  <option value="h5" <?php selected($max_level, 'h5'); ?>>
                      <?php esc_html_e('Display up to H5', 'cc-smart-toc'); ?>
                  </option>

                  <option value="h6" <?php selected($max_level, 'h6'); ?>>
                      <?php esc_html_e('Display up to H6', 'cc-smart-toc'); ?>
                  </option>

								</select>

								<p class="description">
									<?php esc_html_e('Select how deep the Table of Contents should expand.', 'cc-smart-toc'); ?>
								</p>
							</td>
						</tr>

						<!-- Min Headings -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Display When', 'cc-smart-toc'); ?>
							</th>
							<td>
								<select name="cc_toc_min_headings" style="width:60px;">
									<?php for ($i = 2; $i <= 10; $i++): ?>
									<option value="<?php echo esc_attr( $i ); ?>" <?php selected($min_headings, $i); ?>>
	<?php echo esc_html( $i ); ?>
</option>
									<?php endfor; ?>
								</select>
								<?php esc_html_e('or more headings are present', 'cc-smart-toc'); ?>
							</td>
						</tr>

          						<!-- Delete plugin data on uninstall -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Uninstall', 'cc-smart-toc'); ?>
							</th>
							<td>
								<label>
									<input
										type="checkbox"
										name="cc_toc_delete_data_on_uninstall"
										value="1"
										<?php checked((string) get_option('cc_toc_delete_data_on_uninstall', '1'), '1'); ?>
									/>
									<?php esc_html_e('Delete plugin settings when uninstalling this plugin', 'cc-smart-toc'); ?>
								</label>

								<p class="description">
									<?php esc_html_e('If enabled, all plugin options will be removed when you uninstall the plugin. If disabled, settings will be kept in the database.', 'cc-smart-toc'); ?>
								</p>
							</td>
						</tr>
					</tbody>

            
				</table>
			</div>


<h2><?php esc_html_e('Display Position', 'cc-smart-toc'); ?></h2>

			<div class="table-wrap">
				<table class="form-table" role="presentation">
					<tbody>

						<!-- TOC Display Positions -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Display In-Content TOC (Auto Insert)', 'cc-smart-toc'); ?>

                <!-- Display inline Table of Contents (auto-inserted) -->
							</th>
							<td>

								<label class="switch">
									<input type="checkbox" id="cc_toc_pos_top" name="cc_toc_positions[]" value="top"
										<?php checked(in_array('top', $positions, true)); ?>>
									<span class="slider round"></span>
								</label>
								<div id="cc_position_in_content" style="padding:1rem 0;">
									<strong><?php esc_html_e('Position in Content', 'cc-smart-toc'); ?></strong><br>
                  
									<select name="cc_toc_auto_insert_mode">
										<option value="top" <?php selected($auto_insert, 'top'); ?>>
											<?php esc_html_e('Top of content', 'cc-smart-toc'); ?>
										</option>
										<option value="before_first_heading" <?php selected($auto_insert, 'before_first_heading'); ?>>
											<?php esc_html_e('Before first heading', 'cc-smart-toc'); ?>
										</option>
										<option value="after_first_paragraph" <?php selected($auto_insert, 'after_first_paragraph'); ?>>
											<?php esc_html_e('After first paragraph', 'cc-smart-toc'); ?>
										</option>
									</select>


									<p><strong><?php esc_html_e('Initial display settings', 'cc-smart-toc'); ?></strong>
									</p>
									<label>
										<input type="radio" name="cc_toc_default_state" value="open"
											<?php checked($default_state, 'open'); ?>>
										<?php esc_html_e('Expanded', 'cc-smart-toc'); ?>
									</label><br>

									<label>
										<input type="radio" name="cc_toc_default_state" value="closed"
											<?php checked($default_state, 'closed'); ?>>
										<?php esc_html_e('Collapsed', 'cc-smart-toc'); ?>
									</label>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<?php esc_html_e('Display Floating Side TOC (Fixed)', 'cc-smart-toc'); ?>
                
							</th>
							<td>
								<label class="switch">
									<input type="checkbox" id="cc_toc_pos_left" name="cc_toc_positions[]" value="left"
										<?php checked(in_array('left', $positions, true)); ?>>
									<span class="slider round"></span>
								</label>

								<div id="cc-toggle-position" style="padding:1rem 0;">

									<strong><?php esc_html_e('TOC Display Position', 'cc-smart-toc'); ?></strong><br>
									<label>
										<input type="radio" name="cc_toc_side_position" value="left"
											<?php checked($side_position, 'left'); ?>>
										<?php esc_html_e('Left', 'cc-smart-toc'); ?>
									</label><br>
									<label>
										<input type="radio" name="cc_toc_side_position" value="right"
											<?php checked($side_position, 'right'); ?>>
										<?php esc_html_e('Right', 'cc-smart-toc'); ?>
									</label><br>

									<p>
										<strong><?php esc_html_e('TOC Toggle Position', 'cc-smart-toc'); ?></strong><br>
										<label>
											<input type="radio" name="cc_toc_handle_align" value="top"
												<?php checked($handle_align, 'top'); ?>>
											<?php esc_html_e('Top', 'cc-smart-toc'); ?>
										</label><br>
										<label>
											<input type="radio" name="cc_toc_handle_align" value="middle"
												<?php checked($handle_align, 'middle'); ?>>
											<?php esc_html_e('Middle', 'cc-smart-toc'); ?>
										</label><br>
										<label>
											<input type="radio" name="cc_toc_handle_align" value="bottom"
												<?php checked($handle_align, 'bottom'); ?>>
											<?php esc_html_e('Bottom', 'cc-smart-toc'); ?>
										</label>
									</p>

								</div>

                    <div id="cc-table-offset" style="padding:1rem 0;">
                      <strong><?php esc_html_e('TOC Top Offset', 'cc-smart-toc'); ?></strong>
                      <input
                        type="number"
                        name="cc_toc_scrollspy_offset"
                        value="<?php echo esc_attr($scrollspy_offset); ?>" min="0" step="1" 
                        style="width:65px;"
                      /> 
                      <?php esc_html_e('px', 'cc-smart-toc'); ?>
                    </div>

                    <div id="cc-table-offset-side" style="padding:1rem 0;">
                      <strong><?php esc_html_e('TOC Side Offset', 'cc-smart-toc'); ?></strong>
                      <input
                        type="number"
                        name="cc_toc_scrollspy_offset_side"
                        value="<?php echo esc_attr($scrollspy_offset_side); ?>" min="0" step="1" 
                        style="width:65px;"
                      /> 
                      <?php esc_html_e('px', 'cc-smart-toc'); ?>

                      <p style="margin:2rem 0 4px 0;">
                        <label>
                          <input
                            type="checkbox"
                            name="cc_toc_close_on_click_desktop"
                            value="1"
                            <?php checked(!empty($close_on_click_desktop)); ?>
                          />
                          <?php esc_html_e('Click to close the table of contents on desktop', 'cc-smart-toc'); ?>
                        </label>
                      </p>
                  </div>


								</div>

							</td>
						</tr>


<!-- Scroll offset setting for fixed-position sidebar TOC -->
<tr>
  <th scope="row">
    <?php esc_html_e('Display in Widgets', 'cc-smart-toc'); ?>
  </th>
  <td>


    <strong><?php esc_html_e('Fix TOC Position After Scrolling', 'cc-smart-toc'); ?></strong>

    <input type="number" name="cc_toc_fix_threshold"
           value="<?php echo esc_attr($fix_threshold); ?>" 
           min="0" step="1" style="width: 65px;" /> <?php esc_html_e('px', 'cc-smart-toc');?>


    <p class="description" style="margin:2rem 0;">
      <?php esc_html_e('When the user scrolls down to this vertical offset (in pixels), the sidebar widget TOC will become fixed to the top of the screen. You may adjust this value to avoid overlapping with a sticky header or navigation bar.', 'cc-smart-toc'); ?>
    </p>

<?php esc_html_e('Go to Appearance -> Widgets and add this plugin to your desired sidebar.', 'cc-smart-toc'); ?>
  </td>
</tr>




					</tbody>
				</table>
			</div>


<div class="cc-settings-two-col" id="cc-preview-scope">
  <!-- Left: settings -->
  <div class="cc-settings-main">

			<h2><?php esc_html_e('Title and List Style', 'cc-smart-toc'); ?></h2>
			<p><?php esc_html_e('Configure the lists or numbering style and title for the table of contents.', 'cc-smart-toc'); ?></p>

			<div class="table-wrap">
				<table class="form-table" role="presentation">
					<tbody>

          	<!-- TOC Title Label -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Table of Contents Title', 'cc-smart-toc'); ?>
							</th>
							<td>
								<input type="text" name="cc_toc_title_label"
									value="<?php echo esc_attr($toc_label); ?>"
									style="width:200px;" placeholder="<?php echo esc_attr__('Table of Contents', 'cc-smart-toc'); ?>">
							</td>
						</tr>

						<!-- Numbering Style -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Default Counter Style', 'cc-smart-toc'); ?>
							</th>
							<td>
								<select name="cc_toc_numbering_style" id="cc_toc_style" style="width:260px;">

									<!-- 1. Basic -->
									<optgroup label="<?php echo esc_attr__('Basic', 'cc-smart-toc'); ?>">
										<option value="none" <?php selected($numbering_style, 'none'); ?>><?php esc_html_e('None', 'cc-smart-toc'); ?>
										</option>
										<option value="disc" <?php selected($numbering_style, 'disc'); ?>><?php esc_html_e('Disc', 'cc-smart-toc'); ?>
											(•)</option>
										<option value="circle" <?php selected($numbering_style, 'circle'); ?>><?php esc_html_e('Circle', 'cc-smart-toc'); ?>
											(○)</option>
										<option value="square" <?php selected($numbering_style, 'square'); ?>><?php esc_html_e('Square', 'cc-smart-toc'); ?>
											(□)</option>
										<option value="hyphen" <?php selected($numbering_style, 'hyphen'); ?>><?php esc_html_e('Hyphen', 'cc-smart-toc'); ?>
											(-)</option>
										<option value="bullet" <?php selected($numbering_style, 'bullet'); ?>><?php esc_html_e('Bullet', 'cc-smart-toc'); ?>
											(●)</option>
										<option value="dot" <?php selected($numbering_style, 'dot'); ?>><?php esc_html_e('Dot', 'cc-smart-toc'); ?>
											(·)</option>
										<option value="arrow-single" <?php selected($numbering_style, 'arrow-single'); ?>><?php esc_html_e('Arrow', 'cc-smart-toc'); ?>
											(→)</option>
										<option value="arrow-double" <?php selected($numbering_style, 'arrow-double'); ?>><?php esc_html_e('Double Arrow', 'cc-smart-toc'); ?>
											(»)</option>
										<option value="arrow-medium" <?php selected($numbering_style, 'arrow-medium'); ?>><?php esc_html_e('Medium Arrow', 'cc-smart-toc'); ?>
											(›)</option>
									</optgroup>


									<!-- 2. Numbered -->
									<optgroup label="<?php echo esc_attr__('Numbered', 'cc-smart-toc'); ?>">
										<option value="number" <?php selected($numbering_style, 'number'); ?>><?php esc_html_e('Number', 'cc-smart-toc'); ?>
											(1, 2, 3)</option>

										<option value="decimal-leading-zero" <?php selected($numbering_style, 'decimal-leading-zero'); ?>>
											<?php esc_html_e('Decimal Leading Zero', 'cc-smart-toc'); ?>（01, 02, 03）
										</option>

										<option value="decimal" <?php selected($numbering_style, 'decimal'); ?>>
											<?php esc_html_e('Decimal', 'cc-smart-toc'); ?>（1 , 1.1 , 1.1.1 , 1.1.1.1）
										</option>

										<option value="upper-roman" <?php selected($numbering_style, 'upper-roman'); ?>>
											<?php esc_html_e('Upper Roman', 'cc-smart-toc'); ?>（I, I.A, I.A.1, I.A.1.1）
										</option>

										<option value="lower-roman" <?php selected($numbering_style, 'lower-roman'); ?>>
											<?php esc_html_e('Lower Roman', 'cc-smart-toc'); ?>（i, i.a, i.a.1, i.a.1.1）
										</option>

										<option value="upper-alpha" <?php selected($numbering_style, 'upper-alpha'); ?>>
											<?php esc_html_e('Upper Alpha', 'cc-smart-toc'); ?>（A, A.1, A.1.a, A.1.a.1）
										</option>

										<option value="lower-alpha" <?php selected($numbering_style, 'lower-alpha'); ?>>
											<?php esc_html_e('Lower Alpha', 'cc-smart-toc'); ?>（a, a.1, a.1.a, a.1.a.1）
										</option>

										<option value="cjk-informal" <?php selected($numbering_style, 'cjk-informal'); ?>>
											<?php esc_html_e('CJK Informal', 'cc-smart-toc'); ?>（一,（一）, (1), 1）
										</option>

										<option value="cjk-formal" <?php selected($numbering_style, 'cjk-formal'); ?>>
											<?php esc_html_e('CJK Formal', 'cc-smart-toc'); ?>（壹, (壹), 1, (1)）
										</option>

										<option value="apa-zh" <?php selected($numbering_style, 'apa-zh'); ?>>
											<?php esc_html_e('APA Chinese', 'cc-smart-toc'); ?>（壹, 一, (一), 1）
										</option>

										<option value="apa-en" <?php selected($numbering_style, 'apa-en'); ?>>
											<?php esc_html_e('APA English', 'cc-smart-toc'); ?>（I, A, (A), a）
										</option>
									</optgroup>


									<!-- 3. Numbered + Basic (Mixed Numbering & Unnumbered) -->
									<optgroup label="<?php echo esc_attr__('Mixed', 'cc-smart-toc'); ?>">
										<option value="mix-num-1" <?php selected($numbering_style, 'mix-num-1'); ?>>1
											, - , ▸ , ·</option>
										<option value="mix-num-2" <?php selected($numbering_style, 'mix-num-2'); ?>>1
											, ○ , ▸ , ·</option>
										<option value="mix-num-3" <?php selected($numbering_style, 'mix-num-3'); ?>>1
											, □ , ▸ , ·</option>
										<option value="mix-num-4" <?php selected($numbering_style, 'mix-num-4'); ?>>1
											, 1.1 , ○ , ·</option>
										<option value="mix-basic-1" <?php selected($numbering_style, 'mix-basic-1'); ?>>●
											, ○ , ▸ , ·</option>
										<option value="mix-basic-2" <?php selected($numbering_style, 'mix-basic-2'); ?>>□
											, ○ , ▸ , ·</option>
										<option value="mix-basic-3" <?php selected($numbering_style, 'mix-basic-3'); ?>>●
											, - , ▸ , ·</option>
										<option value="mix-basic-4" <?php selected($numbering_style, 'mix-basic-4'); ?>>○
											, ▸ , · , ·</option>
										<option value="mix-basic-5" <?php selected($numbering_style, 'mix-basic-5'); ?>>●
											, □ , ▸ , ·</option>
									</optgroup>

								</select>
							</td>
						</tr>
						<!-- Custom Mode: Per-Level Counter Style -->
						<tr>
							<th scope="row">
								<?php esc_html_e('Custom Counter Style', 'cc-smart-toc'); ?>
							</th>
							<td>

								<label>
								<?php $custom_mode = !empty(get_option('cc_toc_custom_mode', 0)); ?>
                  <input type="checkbox" name="cc_toc_custom_mode" value="1"
	                <?php checked($custom_mode); ?>>
									<?php esc_html_e('Enable custom mode (overrides all preset styles above)', 'cc-smart-toc'); ?>
								</label>


								<div style="margin-top:12px; padding:10px; border:1px solid #ddd;">

									<strong><?php esc_html_e('H2 Style:', 'cc-smart-toc'); ?></strong><br>
									<select name="cc_toc_custom_h2" style="width:200px;">
										<option value="" <?php selected(get_option('cc_toc_custom_h2', ''), ''); ?>><?php esc_html_e('None', 'cc-smart-toc'); ?>
										</option>
										<option value="%1" <?php selected(get_option('cc_toc_custom_h2'), '%1'); ?>><?php esc_html_e('Number', 'cc-smart-toc'); ?>
											(1)</option>
										<option value="%1z" <?php selected(get_option('cc_toc_custom_h2'), '%1z'); ?>><?php esc_html_e('Zero Number', 'cc-smart-toc'); ?>
											(01)</option>

										<option value="●" <?php selected(get_option('cc_toc_custom_h2'), '●'); ?>><?php esc_html_e('Bullet', 'cc-smart-toc'); ?>
											(●)</option>

										<option value="•" <?php selected(get_option('cc_toc_custom_h2'), '•'); ?>><?php esc_html_e('Disc', 'cc-smart-toc'); ?>
											(•)</option>
										<option value="-" <?php selected(get_option('cc_toc_custom_h2'), '-'); ?>><?php esc_html_e('Dash', 'cc-smart-toc'); ?>
											(-)</option>
									</select>


									<br><br>

									<strong><?php esc_html_e('H3 Style:', 'cc-smart-toc'); ?></strong><br>
									<select name="cc_toc_custom_h3" style="width:200px;">
										<option value="" <?php selected(get_option('cc_toc_custom_h3', ''), ''); ?>><?php esc_html_e('None', 'cc-smart-toc'); ?>
										</option>
										<option value="%1" <?php selected(get_option('cc_toc_custom_h3'), '%1'); ?>><?php esc_html_e('Number', 'cc-smart-toc'); ?>
											(1)</option>
										<option value="%1z" <?php selected(get_option('cc_toc_custom_h3'), '%1z'); ?>><?php esc_html_e('Zero Number', 'cc-smart-toc'); ?>
											(01)</option>
                    <option value="●" <?php selected(get_option('cc_toc_custom_h3'), '●'); ?>><?php esc_html_e('Bullet', 'cc-smart-toc'); ?>
											(●)</option>
										<option value="•" <?php selected(get_option('cc_toc_custom_h3'), '•'); ?>><?php esc_html_e('Disc', 'cc-smart-toc'); ?>
											(•)</option>
										<option value="-" <?php selected(get_option('cc_toc_custom_h3'), '-'); ?>><?php esc_html_e('Dash', 'cc-smart-toc'); ?>
											(-)</option>
									</select>

									<br><br>

									<strong><?php esc_html_e('H4 Style:', 'cc-smart-toc'); ?></strong><br>
									<select name="cc_toc_custom_h4" style="width:200px;">
										<option value="" <?php selected(get_option('cc_toc_custom_h4', ''), ''); ?>><?php esc_html_e('None', 'cc-smart-toc'); ?>
										</option>
			
                    <option value="○" <?php selected(get_option('cc_toc_custom_h4'), '○'); ?>><?php esc_html_e('Circle', 'cc-smart-toc'); ?>
											(○)</option>
                    <option value="▸" <?php selected(get_option('cc_toc_custom_h4'), '▸'); ?>><?php esc_html_e('Chevron', 'cc-smart-toc'); ?>
											(▸)</option>
										<option value="•" <?php selected(get_option('cc_toc_custom_h4'), '•'); ?>><?php esc_html_e('Disc', 'cc-smart-toc'); ?>
											(•)</option>
										<option value="-" <?php selected(get_option('cc_toc_custom_h4'), '-'); ?>><?php esc_html_e('Dash', 'cc-smart-toc'); ?>
											(-)</option>
									</select>

									<br><br>
				          <strong><?php esc_html_e('H5 Style:', 'cc-smart-toc'); ?></strong><br>
									<select name="cc_toc_custom_h5" style="width:200px;">
										<option value="" <?php selected(get_option('cc_toc_custom_h5', ''), ''); ?>><?php esc_html_e('None', 'cc-smart-toc'); ?>
										</option>
										<option value="•" <?php selected(get_option('cc_toc_custom_h5'), '•'); ?>><?php esc_html_e('Disc', 'cc-smart-toc'); ?>
											(•)</option>
										<option value="-" <?php selected(get_option('cc_toc_custom_h5'), '-'); ?>><?php esc_html_e('Dash', 'cc-smart-toc'); ?>
											(-)</option>
                    <option value="▸" <?php selected(get_option('cc_toc_custom_h5'), '▸'); ?>><?php esc_html_e('Chevron', 'cc-smart-toc'); ?>
											(▸)</option>
									</select>

								</div>

							</td>
						</tr>
					</tbody>
				</table>
			</div>

        <h2><?php esc_html_e('Appearance & Colors', 'cc-smart-toc'); ?></h2>

      <div class="table-wrap">
        <table class="form-table" role="presentation">
          <tbody>

            <!-- frame style -->
            <tr>
              <th scope="row"><?php esc_html_e('Frame Style', 'cc-smart-toc'); ?></th>
              <td>
                <?php
                $frame = get_option('cc_toc_frame_style', 'thin');
    $frame_opts = [
      'none'   => __('None', 'cc-smart-toc'),
      'thin'   => __('Thin', 'cc-smart-toc'),
      'medium'  => __('Thick', 'cc-smart-toc'),
      'tb'     => __('Top & Bottom', 'cc-smart-toc'),
      'shadow' => __('Shadow', 'cc-smart-toc'),
    ];
    foreach ($frame_opts as $val => $label) :
        ?>
                  <label style="margin-right:14px;display:inline-block;">
                    <input type="radio" name="cc_toc_frame_style" value="<?php echo esc_attr($val); ?>" <?php checked($frame, $val); ?> />
                    <?php echo esc_html($label); ?>
                  </label>
                <?php endforeach; ?>
              </td>
            </tr>

 <!-- theme color -->
<tr>
  <th scope="row"><?php esc_html_e('Theme Color', 'cc-smart-toc'); ?></th>
  <td>
    <?php
    $theme = get_option('cc_toc_theme_color', 'default');

    $theme_groups = [
      'basic' => [
        'label' => __('Basic', 'cc-smart-toc'),
        'items' => [
          'default' => [
            'label'  => __('Default (Theme)', 'cc-smart-toc'),
            'colors' => ['inherit', 'inherit', 'inherit','inherit', 'inherit',  'inherit'],
          ],
          'transparent' => [
            'label'  => __('Transparent', 'cc-smart-toc'),
            'colors' => ['#333333', '#DDDDDD','transparent' ,'#333333', '#333333', '#333333'],
          ],
          'white' => [
            'label'  => __('White', 'cc-smart-toc'),
            'colors' => ['#333333', '#DDDDDD', '#ffffff','#333333', '#333333',  '#333333'],
          ],
          'light' => [
            'label'  => __('Light', 'cc-smart-toc'),
            'colors' => ['#333333', '#DDDDDD','#f7f7f7', '#333333', '#333333',  '#333333'],
          ],

          'dark' => [
            'label'  => __('Dark', 'cc-smart-toc'),
            'colors' => ['#E0E0E0', '#1E1E1E', '#1E1E1E' ,'#E0E0E0', '#AFCFFF','#E0E0E0'],

          ],
        ],
      ],

      'reading' => [
        'label' => __('Reading Mode', 'cc-smart-toc'),
        'items' => [
          'misty-harbor-blue' => [
            'label'  => __('Misty Harbor Blue', 'cc-smart-toc'),
            'colors' => ['#2F3E4E', '#2F3E4E', '#FFFFFF','#5E7FA3', '#3F6FA0', '#4A5D73'],
          ],
          'pine-smoke-green' => [
            'label'  => __('Pine Smoke Green', 'cc-smart-toc'),
            'colors' => ['#2E3F36', '#2E3F36','#ffffff', '#6F8F7E', '#567E69',  '#4f6b5d'],
          ],
          'aged-paper-umber' => [
            'label'  => __('Aged Paper Umber', 'cc-smart-toc'),
            'colors' => ['#5A3E2B', '#5A3E2B', '#ffffff', '#A0724E', '#8A5B3C', '#7a5a42'],
          ],
          'ink-maroon' => [
            'label'  => __('Ink Maroon', 'cc-smart-toc'),
            'colors' => ['#4B2E2E', '#4B2E2E', '#ffffff', '#8A5A5A', '#7A4040', '#6b4444'],
          ],
          'nightbook-purple' => [
            'label'  => __('Nightbook Purple', 'cc-smart-toc'),
            'colors' => ['#3F364A', '#3F364A', '#ffffff','#7A6A8F', '#6A5A82',  '#5c4f6b'],
          ],
        ],
      ],

      'block' => [
        'label' => __('Block Mode', 'cc-smart-toc'),
        'items' => [
          'block-misty-harbor-blue' => [
            'label'  => __('Misty Harbor Blue (Block)', 'cc-smart-toc'),
            'colors' => ['#2F3E4E', '#EEF3F8', '#EEF3F8', '#5E7FA3', '#3F6FA0', '#4A5D73'],
          ],
          'block-pine-smoke-green' => [
            'label'  => __('Pine Smoke Green (Block)', 'cc-smart-toc'),
            'colors' => ['#2E3F36', '#EFF4F1', '#EFF4F1', '#6F8F7E', '#567E69', '#4F6B5D'],
          ],
          'block-aged-paper-umber' => [
            'label'  => __('Aged Paper Umber (Block)', 'cc-smart-toc'),
            'colors' => ['#5A3E2B', '#F6EFE9', '#F6EFE9', '#A0724E', '#8A5B3C', '#7A5A42'],
          ],
          'block-ink-maroon' => [
            'label'  => __('Ink Maroon (Block)', 'cc-smart-toc'),
           'colors' => ['#4B2E2E', '#F4ECEC', '#F4ECEC', '#8A5A5A', '#7A4040', '#6B4444'],
          ],
          'block-nightbook-purple' => [
            'label'  => __('Nightbook Purple (Block)', 'cc-smart-toc'),
            'colors' => ['#3F364A', '#F1EEF4', '#F1EEF4', '#7A6A8F', '#6A5A82', '#5C4F6B'],
          ],

        ],
      ],
      'highlight' => [
        'label' => __('Highlight Mode', 'cc-smart-toc'),
        'items' => [
          'dual-pink-cyan' => [
            'label'  => __('Pink × Cyan', 'cc-smart-toc'),
            'colors' => ['#FF7FA1', '#FF7FA1', '#FFFFFF', '#877179', '#4FBFB5', '#68D6CB'],
          ],
          'dual-indigo-amber' => [
            'label'  => __('Indigo × Amber', 'cc-smart-toc'),
            'colors' => ['#3A4F7A', '#3A4F7A', '#FFFFFF', '#6A5A3F', '#C08A3F', '#D8A45F'],
          ],
          'dual-purple-teal' => [
            'label'  => __('Purple × Teal', 'cc-smart-toc'),
            'colors' => ['#5A3F6F', '#5A3F6F', '#FFFFFF', '#6A6A6A', '#4F9A92', '#5FB0A8'],
          ],
          'dual-red-mint' => [
            'label'  => __('Red × Mint', 'cc-smart-toc'),
            'colors' => ['#8F2D2D', '#8F2D2D', '#FFFFFF', '#6B6B6B', '#4FBF9F', '#6ED6B6'],

          ],
          'dual-navy-lime' => [
            'label'  => __('Navy × Lime', 'cc-smart-toc'),
            'colors' => ['#24324A', '#24324A', '#FFFFFF', '#5E6A5E', '#8FCF3F', '#A6E05F'],
          ],
        ],
      ],
    ];
    ?>

    <div class="cc-toc-theme-picker cc-theme-layout" style="display:flex;gap:1rem;">
      <div class="cc-theme-left" style="flex:1;">
        <?php foreach ($theme_groups as $group_key => $group) : ?>
          <div class="cc-theme-group">
            <div class="cc-theme-group-title">
              <?php echo esc_html($group['label']); ?>
            </div>
            <div class="cc-theme-grid">

              <?php foreach ($group['items'] as $val => $item) : ?>
                <?php
                // colors order: title,border,background,link,hover,item

                  $c_title = $item['colors'][0] ?? '';
                  $c_border = $item['colors'][1] ?? '';
                  $c_bg = $item['colors'][2] ?? '';
                  $c_link = $item['colors'][3] ?? '';
                  $c_hover = $item['colors'][4] ?? '';
                  $c_item = $item['colors'][5] ?? '';

                  $swatch_orders = [
                    'basic'     => [2],
                    'reading'   => [0, 5],
                    'block'     => [2],
                    'highlight' => [0, 5],
                  ];
                  $swatch_order = $swatch_orders[$group_key] ?? [0, 1, 2, 3, 4, 5];
                  ?>

                <input
                  type="radio"
                  id="cc-theme-<?php echo esc_attr($val); ?>"
                  name="cc_toc_theme_color"
                  value="<?php echo esc_attr($val); ?>"
                  <?php checked($theme, $val); ?>
                  class="cc-theme-radio"
                  data-title="<?php echo esc_attr($c_title); ?>"
                  data-border="<?php echo esc_attr($c_border); ?>"
                  data-bg="<?php echo esc_attr($c_bg); ?>"
                  data-link="<?php echo esc_attr($c_link); ?>"
                  data-hover="<?php echo esc_attr($c_hover); ?>"
                  data-item="<?php echo esc_attr($c_item); ?>"
                  data-group="<?php echo esc_attr($group_key); ?>"
                />
<?php
$theme_short_labels = [
  'default'              => __('Theme', 'cc-smart-toc'),
  'transparent'          => __('Clear', 'cc-smart-toc'),
  'white'                => __('White', 'cc-smart-toc'),
  'light'                => __('Light', 'cc-smart-toc'),
  'dark'                 => __('Dark', 'cc-smart-toc'),

  'misty-harbor-blue'    => __('Calm', 'cc-smart-toc'),
  'pine-smoke-green'     => __('Pine', 'cc-smart-toc'),
  'aged-paper-umber'     => __('Aged', 'cc-smart-toc'),
  'ink-maroon'           => __('Ink', 'cc-smart-toc'),
  'nightbook-purple'     => __('Night', 'cc-smart-toc'),

  'block-misty-harbor-blue' => __('Mist', 'cc-smart-toc'),
  'block-pine-smoke-green'  => __('Moss', 'cc-smart-toc'),
  'block-aged-paper-umber'  => __('Page', 'cc-smart-toc'),
  'block-ink-maroon'        => __('Wine', 'cc-smart-toc'),
  'block-nightbook-purple'  => __('Star', 'cc-smart-toc'),


  'dual-pink-cyan'       => __('Neon', 'cc-smart-toc'),
  'dual-indigo-amber'    => __('Epic', 'cc-smart-toc'),
  'dual-purple-teal'     => __('Nova', 'cc-smart-toc'),
  'dual-red-mint'        => __('Pulse', 'cc-smart-toc'),
  'dual-navy-lime'       => __('Quest', 'cc-smart-toc'),

];
                  ?>

<div class="label-wrap" style="text-align:center;">
             <label
              for="cc-theme-<?php echo esc_attr($val); ?>"
              class="cc-theme-swatch"
              title="<?php echo esc_attr($item['label']); ?>"
              style="
                width:38px;
                height:38px;
                display:inline-flex;
                align-items:center;
                justify-content:center;
                border-radius:50%;
                overflow:hidden;
                box-shadow:inset 0 0 0 1px rgba(0,0,0,.15);
              "
            >
              <?php
                                  $colors = [];
                  foreach ($swatch_order as $i) {
                      $c = $item['colors'][$i] ?? '';
                      if ($c === '' || $c === null) {
                          continue;
                      }
                      $colors[] = $c;
                  }
                  $colors = array_values($colors);
                  $count  = count($colors);

                  if ($count === 1) {
                      $bg = $colors[0];
                  } elseif ($count === 2) {

                      // Split evenly left/right (90deg, hard cut with no gradient)
                      $bg = 'linear-gradient(90deg, '
                          . $colors[0] . ' 0%, ' . $colors[0] . ' 50%, '
                          . $colors[1] . ' 50%, ' . $colors[1] . ' 100%)';
                  } else {

                      // Three colors, each occupying one-third (90deg, hard cut with no gradient)
                      $bg = 'linear-gradient(90deg, '
                          . $colors[0] . ' 0%, ' . $colors[0] . ' 33.333%, '
                          . $colors[1] . ' 33.333%, ' . $colors[1] . ' 66.666%, '
                          . $colors[2] . ' 66.666%, ' . $colors[2] . ' 100%)';
                  }
                  ?>

              <span
                style="
                  width:100%;
                  height:100%;
                  display:block;
                  border-radius:50%;
                  background:<?php echo esc_attr($bg); ?>;
                "
              ></span>

              <span class="cc-swatch-label" style="display:none;">
                <?php echo esc_html($item['label']); ?>
              </span>
            </label>

              <span class="cc-swatch-item-label" style="display:block;">
                <?php
                  $short = $theme_short_labels[$val] ?? '';
                  echo esc_html($short !== '' ? $short : wp_strip_all_tags($item['label']));
                  ?>
              </span>

                </div>

              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

    </div>
  </td>
</tr>
</tbody>
</table>
</div>


  <!-- custom colors -->
<div id="cc-custom-scope">
<h2><?php esc_html_e('Custom Appearance & Colors', 'cc-smart-toc'); ?></h2>

      <div class="table-wrap">
        <table class="form-table" role="presentation">
          <tbody>

                <?php
    $custom = (array) get_option('cc_toc_custom_colors', []);
    $apply  = (array) get_option('cc_toc_custom_apply', []);
    $custom_frame_style = get_option('cc_toc_custom_frame_style', 'thin');

    $fields = [
      'title_color'  => __('Title Color', 'cc-smart-toc'),
      'link_color'   => __('Link Color', 'cc-smart-toc'),
      'bg_color'     => __('Background Color', 'cc-smart-toc'),
      'border_color' => __('Border Color', 'cc-smart-toc'),
      'hover_color'  => __('Hover Color', 'cc-smart-toc'),
      'items_color'  => __('Items Color', 'cc-smart-toc'),
    ];

    $defaults = [
      'title_color'  => '#333333',
      'link_color'   => '#333333',
      'bg_color'     => '',
      'border_color' => '#ddd',
      'hover_color'  => '#999999',
      'items_color'  => '#333333',
    ];

    // border style select
    $border_style_options = [
      'none'   => __('None', 'cc-smart-toc'),
      'thin'   => __('Thin Border', 'cc-smart-toc'),
      'medium'  => __('Thick Border', 'cc-smart-toc'),
      'tb'     => __('Top & Bottom Border', 'cc-smart-toc'),
      'shadow' => __('Shadow', 'cc-smart-toc'),
    ];

    ?>

<tr>
<th scope="row">
        <label style="display:inline-block;min-width:140px;font-weight:600;">
          <?php esc_html_e('Border Style', 'cc-smart-toc'); ?>
        </label>
  </th>
  <td>
        <select name="cc_toc_custom_frame_style">
          <?php foreach ($border_style_options as $k => $text) : ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($custom_frame_style, $k); ?>>
              <?php echo esc_html($text); ?>
            </option>
          <?php endforeach; ?>
        </select>
  </td>
</tr>



                  <?php foreach ($fields as $key => $label) :

                      $val_raw = isset($custom[$key]) ? (string) $custom[$key] : (string) ($defaults[$key] ?? '');
                      $val = cc_toc_sanitize_hex_or_empty($val_raw);
                      ?>
                  <tr><th scope="row">
                      <label style="display:inline-block;min-width:140px;font-weight:600;">
                       
                        <?php echo esc_html($label); ?>
                      </label>
                  </th>
                  <td>

                      <input
                        type="text"
                        class="cc-color-field"
                        name="cc_toc_custom_colors[<?php echo esc_attr($key); ?>]"
                        value="<?php echo esc_attr($val); ?>"
                        data-default-color="<?php echo esc_attr($defaults[$key] ?? ''); ?>"/>


                        <?php
                        if ($val === '') {
                            echo '<span style="font-size:12px;">' . esc_html__('(Blank means transparent)', 'cc-smart-toc') . '</span>';
                        }
                      ?>



                    </td></tr>
                  <?php endforeach; ?>

    <tr><th></th><td>            

                <p style="margin:14px 0 8px 0;">
                  <strong><?php esc_html_e('Apply "Custom Frame & Colors" to:', 'cc-smart-toc'); ?></strong>
                </p>

                <?php
                $apply_opts = [
                  'content' => __('In-content TOC (Auto Insert)', 'cc-smart-toc'),
                  'side'    => __('Floating Side TOC (Fixed)', 'cc-smart-toc'),
                  'sidebar' => __('Sidebar Widget', 'cc-smart-toc'),
                ];

    foreach ($apply_opts as $val => $label) :
        ?>
                  <label style="margin-right:14px;display:inline-block;">
                    <input
                      type="checkbox"
                      name="cc_toc_custom_apply[]"
                      value="<?php echo esc_attr($val); ?>"
                      <?php checked(in_array($val, $apply, true)); ?>
                    />
                    <?php echo esc_html($label); ?>
                  </label><br>
                <?php endforeach; ?>
              </td>
            </tr>

          </tbody>
        </table>
      </div>
    </div>



</div>
  <!-- Right: sticky preview -->
  <aside class="cc-settings-preview">


    <h2 style="text-align:center;">Live Preview</h2>


        <div class="cc-theme-preview-wrap">

          <div id="cc-theme-preview" class="cc-theme-preview">
            <div class="cc-preview-head">
              <div class="cc-preview-toc-title"><?php esc_html_e('Table of Contents', 'cc-smart-toc'); ?>

      <span class="preview-icon"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" class="icon"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M11 6h9" /><path d="M11 12h9" /><path d="M12 18h8" /><path d="M4 16a2 2 0 1 1 4 0c0 .591 -.5 1 -1 1.5l-3 2.5h4" /><path d="M6 10v-6l-2 2" /></svg></span>
    </div>


            </div>

            <div class="cc-preview-body">
              <div class="cc-preview-h2">
                <span class="cc-preview-num" data-level="h2" data-index="1"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 1-1', 'cc-smart-toc'); ?></span>
              </div>

            
              <div class="cc-preview-h2">
                <span class="cc-preview-num" data-level="h2" data-index="2"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 1-2', 'cc-smart-toc'); ?></span>
              </div>

              <div class="cc-preview-h3">
                <span class="cc-preview-num" data-level="h3" data-index="3"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 2-2-1', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h4">
                <span class="cc-preview-num" data-level="h4" data-index="4"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 3-1-1', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h4">
                <span class="cc-preview-num" data-level="h4" data-index="4"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 3-1-2', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h3">
                <span class="cc-preview-num" data-level="h3" data-index="3"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 2-2-2', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h4">
                <span class="cc-preview-num" data-level="h4" data-index="4"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 3-2-1', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h3">
                <span class="cc-preview-num" data-level="h3" data-index="3"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 2-2-3', 'cc-smart-toc'); ?></span>
              </div>

                <div class="cc-preview-h2">
                <span class="cc-preview-num" data-level="h2" data-index="1"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 1-3', 'cc-smart-toc'); ?></span>
              </div>

              <div class="cc-preview-h3">
                <span class="cc-preview-num" data-level="h3" data-index="1"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 2-3-1', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h4">
                <span class="cc-preview-num" data-level="h4" data-index="4"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 3-1-1', 'cc-smart-toc'); ?></span>
              </div>

              <div class="cc-preview-h4">
                <span class="cc-preview-num" data-level="h4" data-index="4"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 3-1-2', 'cc-smart-toc'); ?></span>
              </div>


              <div class="cc-preview-h2">
                <span class="cc-preview-num" data-level="h2" data-index="1"></span>
                <span class="cc-preview-text"><?php esc_html_e('Heading Level 1-4', 'cc-smart-toc'); ?></span>
              </div>

            </div>
          </div>

          <input type="hidden" id="cc-theme-preview-borderless" value="<?php echo esc_attr__('Border disabled for this theme.', 'cc-smart-toc'); ?>" />
        </div>

 </aside>
</div>




			<!-- Custom CSS -->

<h2><?php esc_html_e('Custom CSS', 'cc-smart-toc'); ?></h2>

<div class="table-wrap">
	<table class="form-table" role="presentation">
		<tbody>
			<tr>
				<th scope="row">
					<?php esc_html_e('Custom CSS', 'cc-smart-toc'); ?>
				</th>
				<td>
					<textarea name="cc_toc_custom_css" rows="10"
	style="width:100%; max-width:700px; font-family: monospace;"
	placeholder="<?php echo esc_attr__(".cc-toc { }\n.cc-toc ul li { }", 'cc-smart-toc'); ?>"><?php
    echo esc_textarea((string) get_option('cc_toc_custom_css', ''));
    ?></textarea>

					<p class="description">
						<?php esc_html_e('Custom CSS will be applied to the TOC frontend output only.', 'cc-smart-toc'); ?>
					</p>
				</td>
			</tr>
                </tbody>
                </table>
              </div>


<h2><?php esc_html_e('Shortcode & Block Editor', 'cc-smart-toc'); ?></h2>

<div class="table-wrap">
	<table class="form-table" role="presentation">
		<tbody>

			<!-- Shortcode -->
			<tr>
				<th scope="row">
					<?php esc_html_e('Shortcode', 'cc-smart-toc'); ?>
				</th>
				<td>
			
          <?php
                printf(
                    wp_kses_post(
                    /* translators: %s: shortcode example, e.g. [cc_toc] */
__('Shortcode usage example: %s. Use the shortcode to insert the table of contents anywhere in a post. In code, use add_shortcode("cc_toc").', 'cc-smart-toc')
                    ),
                    '<strong>[cc_toc]</strong>'
                );
    ?>
				</td>
			</tr>

			<!-- Block Editor -->
			<tr>
				<th scope="row">
					<?php esc_html_e('Block Editor', 'cc-smart-toc'); ?>
				</th>
				<td>
					<?php esc_html_e('In the block editor, you can insert Smart TOC anywhere in a post.', 'cc-smart-toc'); ?>
				</td>
			</tr>

		</tbody>
	</table>
</div>



			<?php submit_button(); ?>
	</form>
</div>
<?php
}
?>