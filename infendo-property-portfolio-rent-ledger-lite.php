<?php
/**
 * Plugin Name: Infendo Property Portfolio and Rent Ledger Lite
 * Plugin URI: https://studio.infendo.com/
 * Description: WordPress-native properties and units directory, manual rent ledger, maintenance work orders, and [infendo_rental_apply] rental application form.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Author: Infendo Collective
 * Author URI: https://infendo.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: infendo-property-portfolio-rent-ledger-lite
 */

defined('ABSPATH') || exit;

/**
 * Retrieve the normalized plugin dataset stored in WordPress options.
 */
function infendo_pprl_get_data(): array {
    $data = get_option('infendo_pprl_data', []);
    if (!is_array($data)) {
        $data = [];
    }

    $normalized = wp_parse_args($data, [
        'properties'   => [],
        'ledger'       => [],
        'work_orders'  => [],
        'applications' => [],
    ]);

    foreach (['properties', 'ledger', 'work_orders', 'applications'] as $bucket) {
        if (!is_array($normalized[$bucket])) {
            $normalized[$bucket] = [];
        }
    }

    return $normalized;
}

add_action('admin_menu', static function (): void {
    add_menu_page(
        __('Infendo Property Portfolio and Rent Ledger Lite', 'infendo-property-portfolio-rent-ledger-lite'),
        __('Property Ledger', 'infendo-property-portfolio-rent-ledger-lite'),
        'manage_options',
        'infendo-property-ledger-lite',
        'infendo_pprl_admin_page',
        'dashicons-building',
        58
    );
});

add_action('admin_enqueue_scripts', static function (string $hook): void {
    if ($hook !== 'toplevel_page_infendo-property-ledger-lite') {
        return;
    }

    wp_enqueue_style(
        'infendo-pprl-admin-ui',
        plugins_url('assets/admin-ui.css', __FILE__),
        [],
        '1.0.0'
    );
});

/**
 * Render and process the [infendo_rental_apply] frontend rental application form.
 */
function infendo_pprl_rental_apply_shortcode($atts = []): string {
    unset($atts);

    $data     = infendo_pprl_get_data();
    $msg_type = '';
    $msg_text = '';

    if (isset($_POST['infendo_pprl_apply_submit'])) {
        $nonce = isset($_POST['infendo_pprl_apply_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['infendo_pprl_apply_nonce']))
            : '';

        if (!wp_verify_nonce($nonce, 'infendo_pprl_apply_form')) {
            $msg_type = 'error';
            $msg_text = __('Security verification failed. Please reload the page and try again.', 'infendo-property-portfolio-rent-ledger-lite');
        } elseif (!empty($_POST['infendo_pprl_hp'])) {
            return '';
        } else {
            $app = [
                'id'           => wp_generate_uuid4(),
                'name'         => sanitize_text_field(wp_unslash($_POST['applicant_name'] ?? '')),
                'email'        => sanitize_email(wp_unslash($_POST['applicant_email'] ?? '')),
                'phone'        => sanitize_text_field(wp_unslash($_POST['applicant_phone'] ?? '')),
                'property'     => sanitize_text_field(wp_unslash($_POST['property_name'] ?? '')),
                'move_in_date' => sanitize_text_field(wp_unslash($_POST['move_in_date'] ?? '')),
                'income'       => sanitize_text_field(wp_unslash($_POST['monthly_income'] ?? '')),
                'notes'        => sanitize_textarea_field(wp_unslash($_POST['notes'] ?? '')),
                'created_at'   => wp_date('Y-m-d H:i:s'),
            ];

            if ($app['name'] !== '' && is_email($app['email'])) {
                array_unshift($data['applications'], $app);
                update_option('infendo_pprl_data', $data, false);
                $msg_type = 'success';
                $msg_text = __('Application received. Thank you!', 'infendo-property-portfolio-rent-ledger-lite');
            } else {
                $msg_type = 'error';
                $msg_text = __('Please provide your name and a valid email address.', 'infendo-property-portfolio-rent-ledger-lite');
            }
        }
    }

    ob_start();
    ?>
    <form method="post" class="infendo-pprl-apply-form" style="max-width:560px;display:grid;gap:12px;">
      <?php if ($msg_text !== '' && $msg_type === 'success') : ?>
        <div role="status" style="padding:12px 16px;border-radius:8px;background:#ecfdf5;border:1px solid #10b981;color:#065f46;margin-bottom:4px;"><?php echo esc_html($msg_text); ?></div>
      <?php elseif ($msg_text !== '' && $msg_type === 'error') : ?>
        <div role="alert" style="padding:12px 16px;border-radius:8px;background:#fef2f2;border:1px solid #ef4444;color:#991b1b;margin-bottom:4px;"><?php echo esc_html($msg_text); ?></div>
      <?php endif; ?>

      <?php wp_nonce_field('infendo_pprl_apply_form', 'infendo_pprl_apply_nonce'); ?>
      <input type="text" name="infendo_pprl_hp" value="" style="display:none;" tabindex="-1" autocomplete="off" aria-hidden="true" />

      <label>
        <?php esc_html_e('Full Name *', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <input type="text" name="applicant_name" required style="width:100%;padding:8px 10px;" />
      </label>

      <label>
        <?php esc_html_e('Email Address *', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <input type="email" name="applicant_email" required style="width:100%;padding:8px 10px;" />
      </label>

      <label>
        <?php esc_html_e('Phone', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <input type="text" name="applicant_phone" style="width:100%;padding:8px 10px;" />
      </label>

      <label>
        <?php esc_html_e('Property / Unit', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <select name="property_name" style="width:100%;padding:8px 10px;">
          <option value=""><?php esc_html_e('General Application', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
          <?php foreach ($data['properties'] as $p) : ?>
            <?php $prop_name = (string) ($p['name'] ?? ''); ?>
            <?php if ($prop_name !== '') : ?>
              <option value="<?php echo esc_attr($prop_name); ?>"><?php echo esc_html($prop_name); ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </label>

      <label>
        <?php esc_html_e('Desired Move-In Date', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <input type="date" name="move_in_date" style="width:100%;padding:8px 10px;" />
      </label>

      <label>
        <?php esc_html_e('Monthly Gross Income', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <input type="text" name="monthly_income" placeholder="<?php esc_attr_e('$5,500', 'infendo-property-portfolio-rent-ledger-lite'); ?>" style="width:100%;padding:8px 10px;" />
      </label>

      <label>
        <?php esc_html_e('Notes', 'infendo-property-portfolio-rent-ledger-lite'); ?><br>
        <textarea name="notes" rows="3" style="width:100%;padding:8px 10px;"></textarea>
      </label>

      <button type="submit" name="infendo_pprl_apply_submit" value="1" style="padding:10px 18px;background:#213c30;color:#ffffff;border:0;border-radius:6px;cursor:pointer;font-weight:600;">
        <?php esc_html_e('Submit Rental Application', 'infendo-property-portfolio-rent-ledger-lite'); ?>
      </button>
    </form>
    <?php
    return (string) ob_get_clean();
}
add_shortcode('infendo_rental_apply', 'infendo_pprl_rental_apply_shortcode');

/**
 * Render and process the WP Admin property portfolio and rent ledger dashboard.
 */
function infendo_pprl_admin_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    $data  = infendo_pprl_get_data();
    $saved = '';

    if (
        isset($_POST['infendo_pprl_action']) &&
        check_admin_referer('infendo_pprl_admin_action', 'infendo_pprl_admin_nonce')
    ) {
        $act = sanitize_key(wp_unslash($_POST['infendo_pprl_action']));

        if ($act === 'add_property') {
            $name = sanitize_text_field(wp_unslash($_POST['prop_name'] ?? ''));
            if ($name !== '') {
                $raw_status = sanitize_key(wp_unslash($_POST['prop_status'] ?? 'occupied'));
                $status     = in_array($raw_status, ['occupied', 'vacant'], true) ? $raw_status : 'occupied';
                $doors      = max(1, absint(wp_unslash($_POST['prop_doors'] ?? 1)));
                $rent       = max(0.0, (float) sanitize_text_field(wp_unslash($_POST['prop_rent'] ?? '0')));

                array_unshift($data['properties'], [
                    'id'     => wp_generate_uuid4(),
                    'name'   => $name,
                    'doors'  => $doors,
                    'rent'   => $rent,
                    'status' => $status,
                ]);
                update_option('infendo_pprl_data', $data, false);
                $saved = __('Property added.', 'infendo-property-portfolio-rent-ledger-lite');
            }
        } elseif ($act === 'add_ledger') {
            $tenant = sanitize_text_field(wp_unslash($_POST['tenant_name'] ?? ''));
            if ($tenant !== '') {
                $raw_status = sanitize_key(wp_unslash($_POST['pay_status'] ?? 'paid'));
                $status     = in_array($raw_status, ['paid', 'pending'], true) ? $raw_status : 'paid';
                $amount     = max(0.0, (float) sanitize_text_field(wp_unslash($_POST['amount'] ?? '0')));

                array_unshift($data['ledger'], [
                    'id'     => wp_generate_uuid4(),
                    'tenant' => $tenant,
                    'unit'   => sanitize_text_field(wp_unslash($_POST['unit_name'] ?? '')),
                    'amount' => $amount,
                    'status' => $status,
                    'date'   => sanitize_text_field(wp_unslash($_POST['pay_date'] ?? gmdate('Y-m-d'))),
                ]);
                update_option('infendo_pprl_data', $data, false);
                $saved = __('Ledger entry recorded.', 'infendo-property-portfolio-rent-ledger-lite');
            }
        } elseif ($act === 'add_ticket') {
            $title = sanitize_text_field(wp_unslash($_POST['ticket_title'] ?? ''));
            if ($title !== '') {
                $raw_priority = sanitize_key(wp_unslash($_POST['ticket_priority'] ?? 'normal'));
                $priority     = in_array($raw_priority, ['normal', 'urgent'], true) ? $raw_priority : 'normal';

                array_unshift($data['work_orders'], [
                    'id'       => wp_generate_uuid4(),
                    'title'    => $title,
                    'unit'     => sanitize_text_field(wp_unslash($_POST['ticket_unit'] ?? '')),
                    'priority' => $priority,
                    'status'   => 'open',
                ]);
                update_option('infendo_pprl_data', $data, false);
                $saved = __('Work order created.', 'infendo-property-portfolio-rent-ledger-lite');
            }
        } elseif ($act === 'toggle_ticket') {
            $ticket_id = sanitize_text_field(wp_unslash($_POST['ticket_id'] ?? ''));
            if ($ticket_id !== '') {
                foreach ($data['work_orders'] as $idx => $ticket) {
                    if (($ticket['id'] ?? '') === $ticket_id) {
                        $current = ($ticket['status'] ?? 'open') === 'resolved' ? 'resolved' : 'open';
                        $data['work_orders'][$idx]['status'] = ($current === 'open') ? 'resolved' : 'open';
                        update_option('infendo_pprl_data', $data, false);
                        $saved = ($current === 'open')
                            ? __('Work order marked resolved.', 'infendo-property-portfolio-rent-ledger-lite')
                            : __('Work order reopened.', 'infendo-property-portfolio-rent-ledger-lite');
                        break;
                    }
                }
            }
        }
    }

    $total_doors  = 0;
    $monthly_roll = 0.0;
    foreach ($data['properties'] as $p) {
        $total_doors  += (int) ($p['doors'] ?? 1);
        $monthly_roll += (float) ($p['rent'] ?? 0);
    }
    $open_tickets = count(array_filter(
        $data['work_orders'],
        static fn (array $w): bool => ($w['status'] ?? 'open') === 'open'
    ));
    ?>
    <div class="wrap infendo-pprl-ui">
      <div class="infendo-pprl-shell">
        <div class="infendo-pprl-header">
          <div>
            <div class="infendo-pprl-eyebrow"><?php esc_html_e('Infendo Collective', 'infendo-property-portfolio-rent-ledger-lite'); ?></div>
            <h1><?php esc_html_e('Infendo Property Portfolio and Rent Ledger Lite', 'infendo-property-portfolio-rent-ledger-lite'); ?></h1>
            <p>
              <?php
              echo wp_kses(
                  sprintf(
                      /* translators: %s: shortcode tag */
                      esc_html__('Portfolio overview, properties and units directory, manual rent ledger, maintenance work orders, and %s rental applications.', 'infendo-property-portfolio-rent-ledger-lite'),
                      '<code>[infendo_rental_apply]</code>'
                  ),
                  ['code' => []]
              );
              ?>
            </p>
          </div>
          <a class="button button-primary" href="https://studio.infendo.com/pricing/" target="_blank" rel="noopener noreferrer">
            <?php esc_html_e('Explore Pro Suite', 'infendo-property-portfolio-rent-ledger-lite'); ?>
          </a>
        </div>

        <div class="infendo-pprl-body">
          <?php if ($saved !== '') : ?>
            <div class="notice notice-success inline"><p><?php echo esc_html($saved); ?></p></div>
          <?php endif; ?>

          <div class="infendo-pprl-kpis">
            <div class="infendo-pprl-kpi">
              <div class="infendo-pprl-kpi-label"><?php esc_html_e('Properties', 'infendo-property-portfolio-rent-ledger-lite'); ?></div>
              <div class="infendo-pprl-kpi-val"><?php echo esc_html((string) count($data['properties'])); ?></div>
            </div>
            <div class="infendo-pprl-kpi">
              <div class="infendo-pprl-kpi-label"><?php esc_html_e('Total Units / Doors', 'infendo-property-portfolio-rent-ledger-lite'); ?></div>
              <div class="infendo-pprl-kpi-val"><?php echo esc_html((string) $total_doors); ?></div>
            </div>
            <div class="infendo-pprl-kpi">
              <div class="infendo-pprl-kpi-label"><?php esc_html_e('Target Monthly Rent', 'infendo-property-portfolio-rent-ledger-lite'); ?></div>
              <div class="infendo-pprl-kpi-val">$<?php echo esc_html(number_format_i18n($monthly_roll, 2)); ?></div>
            </div>
            <div class="infendo-pprl-kpi">
              <div class="infendo-pprl-kpi-label"><?php esc_html_e('Open Work Orders', 'infendo-property-portfolio-rent-ledger-lite'); ?></div>
              <div class="infendo-pprl-kpi-val"><?php echo esc_html((string) $open_tickets); ?></div>
            </div>
          </div>

          <div class="infendo-pprl-card">
            <h2><?php esc_html_e('Properties & Units Directory', 'infendo-property-portfolio-rent-ledger-lite'); ?></h2>
            <form method="post" class="infendo-pprl-form">
              <?php wp_nonce_field('infendo_pprl_admin_action', 'infendo_pprl_admin_nonce'); ?>
              <input type="hidden" name="infendo_pprl_action" value="add_property" />
              <input type="text" name="prop_name" placeholder="<?php esc_attr_e('Property or Unit Name', 'infendo-property-portfolio-rent-ledger-lite'); ?>" required />
              <input type="number" name="prop_doors" min="1" value="1" style="width:84px;" aria-label="<?php esc_attr_e('Doors or units', 'infendo-property-portfolio-rent-ledger-lite'); ?>" />
              <input type="number" step="0.01" min="0" name="prop_rent" placeholder="<?php esc_attr_e('Monthly Rent ($)', 'infendo-property-portfolio-rent-ledger-lite'); ?>" />
              <select name="prop_status" aria-label="<?php esc_attr_e('Occupancy status', 'infendo-property-portfolio-rent-ledger-lite'); ?>">
                <option value="occupied"><?php esc_html_e('Occupied', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
                <option value="vacant"><?php esc_html_e('Vacant', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
              </select>
              <button type="submit" class="button button-primary"><?php esc_html_e('Add Property', 'infendo-property-portfolio-rent-ledger-lite'); ?></button>
            </form>
            <div class="infendo-pprl-table-wrap">
              <table class="widefat striped">
                <thead>
                  <tr>
                    <th><?php esc_html_e('Property', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Doors', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Monthly Rent', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Status', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($data['properties'])) : ?>
                    <tr><td colspan="4"><?php esc_html_e('No properties added yet.', 'infendo-property-portfolio-rent-ledger-lite'); ?></td></tr>
                  <?php else : ?>
                    <?php foreach ($data['properties'] as $p) : ?>
                      <?php $p_status = ($p['status'] ?? 'occupied') === 'vacant' ? 'vacant' : 'occupied'; ?>
                      <tr>
                        <td><?php echo esc_html((string) ($p['name'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) (int) ($p['doors'] ?? 1)); ?></td>
                        <td>$<?php echo esc_html(number_format_i18n((float) ($p['rent'] ?? 0), 2)); ?></td>
                        <td><span class="infendo-pprl-badge is-<?php echo esc_attr($p_status); ?>"><?php echo esc_html(ucfirst($p_status)); ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="infendo-pprl-card">
            <h2><?php esc_html_e('Manual Rent Ledger', 'infendo-property-portfolio-rent-ledger-lite'); ?></h2>
            <form method="post" class="infendo-pprl-form">
              <?php wp_nonce_field('infendo_pprl_admin_action', 'infendo_pprl_admin_nonce'); ?>
              <input type="hidden" name="infendo_pprl_action" value="add_ledger" />
              <input type="text" name="tenant_name" placeholder="<?php esc_attr_e('Tenant Name', 'infendo-property-portfolio-rent-ledger-lite'); ?>" required />
              <input type="text" name="unit_name" placeholder="<?php esc_attr_e('Property / Unit', 'infendo-property-portfolio-rent-ledger-lite'); ?>" />
              <input type="number" step="0.01" min="0" name="amount" placeholder="<?php esc_attr_e('Amount ($)', 'infendo-property-portfolio-rent-ledger-lite'); ?>" required />
              <input type="date" name="pay_date" value="<?php echo esc_attr(gmdate('Y-m-d')); ?>" aria-label="<?php esc_attr_e('Payment date', 'infendo-property-portfolio-rent-ledger-lite'); ?>" />
              <select name="pay_status" aria-label="<?php esc_attr_e('Payment status', 'infendo-property-portfolio-rent-ledger-lite'); ?>">
                <option value="paid"><?php esc_html_e('Paid', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
                <option value="pending"><?php esc_html_e('Pending', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
              </select>
              <button type="submit" class="button button-primary"><?php esc_html_e('Log Payment', 'infendo-property-portfolio-rent-ledger-lite'); ?></button>
            </form>
            <div class="infendo-pprl-table-wrap">
              <table class="widefat striped">
                <thead>
                  <tr>
                    <th><?php esc_html_e('Date', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Tenant', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Unit', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Amount', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Status', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($data['ledger'])) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No rent entries recorded yet.', 'infendo-property-portfolio-rent-ledger-lite'); ?></td></tr>
                  <?php else : ?>
                    <?php foreach ($data['ledger'] as $row) : ?>
                      <?php $pay_status = ($row['status'] ?? 'paid') === 'pending' ? 'pending' : 'paid'; ?>
                      <tr>
                        <td><?php echo esc_html((string) ($row['date'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($row['tenant'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($row['unit'] ?? '')); ?></td>
                        <td>$<?php echo esc_html(number_format_i18n((float) ($row['amount'] ?? 0), 2)); ?></td>
                        <td><span class="infendo-pprl-badge is-<?php echo esc_attr($pay_status); ?>"><?php echo esc_html(ucfirst($pay_status)); ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="infendo-pprl-card">
            <h2><?php esc_html_e('Maintenance Work Orders', 'infendo-property-portfolio-rent-ledger-lite'); ?></h2>
            <form method="post" class="infendo-pprl-form">
              <?php wp_nonce_field('infendo_pprl_admin_action', 'infendo_pprl_admin_nonce'); ?>
              <input type="hidden" name="infendo_pprl_action" value="add_ticket" />
              <input type="text" name="ticket_title" placeholder="<?php esc_attr_e('Issue summary (e.g. HVAC filter)', 'infendo-property-portfolio-rent-ledger-lite'); ?>" required />
              <input type="text" name="ticket_unit" placeholder="<?php esc_attr_e('Unit', 'infendo-property-portfolio-rent-ledger-lite'); ?>" />
              <select name="ticket_priority" aria-label="<?php esc_attr_e('Work order priority', 'infendo-property-portfolio-rent-ledger-lite'); ?>">
                <option value="normal"><?php esc_html_e('Normal', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
                <option value="urgent"><?php esc_html_e('Urgent', 'infendo-property-portfolio-rent-ledger-lite'); ?></option>
              </select>
              <button type="submit" class="button button-primary"><?php esc_html_e('Create Work Order', 'infendo-property-portfolio-rent-ledger-lite'); ?></button>
            </form>
            <div class="infendo-pprl-table-wrap">
              <table class="widefat striped">
                <thead>
                  <tr>
                    <th><?php esc_html_e('Issue', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Unit', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Priority', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Status', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Action', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($data['work_orders'])) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No maintenance work orders created yet.', 'infendo-property-portfolio-rent-ledger-lite'); ?></td></tr>
                  <?php else : ?>
                    <?php foreach ($data['work_orders'] as $ticket) : ?>
                      <?php
                      $t_priority = ($ticket['priority'] ?? 'normal') === 'urgent' ? 'urgent' : 'normal';
                      $t_status   = ($ticket['status'] ?? 'open') === 'resolved' ? 'resolved' : 'open';
                      $t_id       = (string) ($ticket['id'] ?? '');
                      ?>
                      <tr>
                        <td><?php echo esc_html((string) ($ticket['title'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($ticket['unit'] ?? '')); ?></td>
                        <td><span class="infendo-pprl-badge is-<?php echo esc_attr($t_priority); ?>"><?php echo esc_html(ucfirst($t_priority)); ?></span></td>
                        <td><span class="infendo-pprl-badge is-<?php echo esc_attr($t_status); ?>"><?php echo esc_html(ucfirst($t_status)); ?></span></td>
                        <td>
                          <?php if ($t_id !== '') : ?>
                            <form method="post" style="display:inline;">
                              <?php wp_nonce_field('infendo_pprl_admin_action', 'infendo_pprl_admin_nonce'); ?>
                              <input type="hidden" name="infendo_pprl_action" value="toggle_ticket" />
                              <input type="hidden" name="ticket_id" value="<?php echo esc_attr($t_id); ?>" />
                              <button type="submit" class="button button-small">
                                <?php echo $t_status === 'open' ? esc_html__('Mark Resolved', 'infendo-property-portfolio-rent-ledger-lite') : esc_html__('Reopen', 'infendo-property-portfolio-rent-ledger-lite'); ?>
                              </button>
                            </form>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="infendo-pprl-card">
            <h2>
              <?php
              echo wp_kses(
                  sprintf(
                      /* translators: %s: shortcode tag */
                      esc_html__('Rental Applications (%s)', 'infendo-property-portfolio-rent-ledger-lite'),
                      '<code>[infendo_rental_apply]</code>'
                  ),
                  ['code' => []]
              );
              ?>
            </h2>
            <p style="margin-top:0;">
              <strong><?php esc_html_e('Total Received:', 'infendo-property-portfolio-rent-ledger-lite'); ?></strong>
              <?php echo esc_html((string) count($data['applications'])); ?>
              —
              <?php
              echo wp_kses(
                  sprintf(
                      /* translators: %s: shortcode tag */
                      esc_html__('Embed %s on any page or post to accept prospective tenant applications.', 'infendo-property-portfolio-rent-ledger-lite'),
                      '<code>[infendo_rental_apply]</code>'
                  ),
                  ['code' => []]
              );
              ?>
            </p>
            <div class="infendo-pprl-table-wrap">
              <table class="widefat striped">
                <thead>
                  <tr>
                    <th><?php esc_html_e('Submitted', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Applicant', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Email', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Phone', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Property / Unit', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Move-In', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Income', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                    <th><?php esc_html_e('Notes', 'infendo-property-portfolio-rent-ledger-lite'); ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($data['applications'])) : ?>
                    <tr><td colspan="8"><?php esc_html_e('No rental applications received yet.', 'infendo-property-portfolio-rent-ledger-lite'); ?></td></tr>
                  <?php else : ?>
                    <?php foreach ($data['applications'] as $app) : ?>
                      <tr>
                        <td><?php echo esc_html((string) ($app['created_at'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['name'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['email'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['phone'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['property'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['move_in_date'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['income'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($app['notes'] ?? '')); ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
            <p class="infendo-pprl-footer-note">
              <?php esc_html_e('Looking for additional landlord tools such as owner portals and online payments?', 'infendo-property-portfolio-rent-ledger-lite'); ?>
              <a href="https://studio.infendo.com/pricing/" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e('View Infendo Collective plans', 'infendo-property-portfolio-rent-ledger-lite'); ?>
              </a>
            </p>
          </div>
        </div>
      </div>
    </div>
    <?php
}
