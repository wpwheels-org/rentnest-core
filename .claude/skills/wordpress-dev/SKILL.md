---
name: wordpress-dev
description: Use when writing or editing WordPress themes, plugins, blocks, theme.json or any PHP that runs inside WordPress. Applies WordPress Coding Standards, security and block theme best practices.
---

# WordPress development rules

## Security
- Escape all output, as late as possible: esc_html(), esc_attr(), esc_url(), wp_kses_post() for allowed HTML.
- Sanitize all input: sanitize_text_field(), sanitize_email(), absint(), wp_unslash() before sanitizing $_POST/$_GET.
- Every form and AJAX/REST write action needs a nonce (wp_nonce_field / check_admin_referer / check_ajax_referer) and a capability check (current_user_can).
- Database queries use $wpdb->prepare(). Never put variables straight into SQL.
- REST routes always define a permission_callback.

## Coding standards
- Follow the WordPress Coding Standards (WPCS) for PHP, JS and CSS.
- Prefix every function, class, constant, option, hook and handle with the plugin or theme slug.
- Wrap every user-facing string in __(), esc_html__() or similar, with the project's text domain.
- Add a file header and guard every PHP file with: defined( 'ABSPATH' ) || exit;

## Hooks and assets
- Never print <script> or <style> tags; use wp_enqueue_script() and wp_enqueue_style() on the correct hook.
- Register post types and taxonomies on init.
- Use the Settings API (register_setting, add_settings_section, add_settings_field) for options pages.
- Clean up on uninstall with uninstall.php when the plugin stores options or data.

## Block themes and blocks
- In block themes, use theme.json for colours, typography, spacing and layout instead of hard-coded CSS.
- Prefer blocks and block patterns over shortcodes when the site uses a block theme.
- Register blocks with block.json and register_block_type().

## Before you finish
- If PHPCS with the WordPress standard is available, run it on the changed files and fix the errors.
- List any rule you could not follow and why.