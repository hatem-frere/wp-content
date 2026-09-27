<?php
/**
 * Admin Dashboard — Vendors Tab
 *
 * Displays all vendor applications with their status, documents,
 * and approve/reject actions. Uses AJAX for approve/reject so the
 * page doesn't reload on each action.
 *
 * @package MogaTravel
 * @since   1.0.0
 *
 * @var WP_User $args['user']    Current user object.
 * @var int     $args['user_id'] Current user ID.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Moga_Vendor_Application' ) ) {
    echo '<p>' . esc_html__( 'Vendor application class not loaded.', 'moga-travel' ) . '</p>';
    return;
}

global $wpdb;

$dashboard_url = get_permalink( get_option( 'moga_page_dashboard' ) );
$current_url   = add_query_arg( 'tab', 'vendors', $dashboard_url );
$handler       = new Moga_Vendor_Application();

// ── Sanitize filter inputs ────────────────────────────────────────────────────

$filter_status  = isset( $_GET['va_status'] )  ? sanitize_key( $_GET['va_status'] )              : '';
$filter_type    = isset( $_GET['va_type'] )    ? sanitize_key( $_GET['va_type'] )                : '';
$filter_search  = isset( $_GET['va_search'] )  ? sanitize_text_field( wp_unslash( $_GET['va_search'] ) ) : '';
$orderby        = isset( $_GET['va_order'] )   ? sanitize_key( $_GET['va_order'] )               : 'submitted_at';
$order          = isset( $_GET['va_dir'] ) && strtoupper( $_GET['va_dir'] ) === 'ASC' ? 'ASC' : 'DESC';
$paged          = isset( $_GET['va_paged'] )   ? max( 1, (int) $_GET['va_paged'] )               : 1;
$per_page       = isset( $_GET['va_per_page'] ) ? (int) $_GET['va_per_page']                     : 20;
$per_page       = in_array( $per_page, array( 10, 20, 25, 50, 100 ), true ) ? $per_page : 20;

// Chip flag.
$va_via_chip         = ! empty( $_GET['va_chip'] );
$active_filter_count = $va_via_chip ? 0 :
    (int) ( $filter_status !== '' )
  + (int) ( $filter_type !== '' )
  + (int) ( $filter_search !== '' );

// ── Fetch data ────────────────────────────────────────────────────────────────

$stats  = $handler->get_stats();
$result = $handler->get_applications( array(
    'status'      => $filter_status,
    'vendor_type' => $filter_type,
    'search'      => $filter_search,
    'orderby'     => $orderby,
    'order'       => $order,
    'per_page'    => $per_page,
    'paged'       => $paged,
) );

$applications = $result['rows'];
$total_rows   = $result['total'];
$total_pages  = max( 1, (int) ceil( $total_rows / $per_page ) );

// ── Sort helpers ──────────────────────────────────────────────────────────────

function moga_va_sort_url( $col, $current_orderby, $current_order, $base_url ) {
    $dir = ( $current_orderby === $col && $current_order === 'DESC' ) ? 'ASC' : 'DESC';
    return add_query_arg( array( 'va_order' => $col, 'va_dir' => $dir ), $base_url );
}

function moga_va_sort_icon( $col, $current_orderby, $current_order ) {
    if ( $current_orderby !== $col ) {
        return '<span class="moga-db-table__sort-icon moga-db-table__sort-icon--neutral" aria-hidden="true">↕</span>';
    }
    return $current_order === 'ASC'
        ? '<span class="moga-db-table__sort-icon moga-db-table__sort-icon--asc" aria-hidden="true">↑</span>'
        : '<span class="moga-db-table__sort-icon moga-db-table__sort-icon--desc" aria-hidden="true">↓</span>';
}

// ── Status badge helper ───────────────────────────────────────────────────────

function moga_va_status_ui( $status ) {
    $map = array(
        'pending'  => array( 'class' => 'warning', 'label' => __( 'Pending',  'moga-travel' ) ),
        'approved' => array( 'class' => 'success', 'label' => __( 'Approved', 'moga-travel' ) ),
        'rejected' => array( 'class' => 'danger',  'label' => __( 'Rejected', 'moga-travel' ) ),
    );
    return $map[ $status ] ?? array( 'class' => 'neutral', 'label' => ucfirst( $status ) );
}

$ajax_nonce = wp_create_nonce( 'moga_nonce' );
?>

<div class="moga-db-vendors">

    <?php // ── Stat Cards ── ?>
    <div class="moga-db-stats moga-db-stats--4col">

        <div class="moga-db-stats__card">
            <div class="moga-db-stats__value"><?php echo esc_html( number_format_i18n( (int) $stats->total ) ); ?></div>
            <div class="moga-db-stats__label"><?php esc_html_e( 'Total Applications', 'moga-travel' ); ?></div>
        </div>

        <div class="moga-db-stats__card moga-db-stats__card--warning">
            <div class="moga-db-stats__value"><?php echo esc_html( number_format_i18n( (int) $stats->pending ) ); ?></div>
            <div class="moga-db-stats__label"><?php esc_html_e( 'Pending Review', 'moga-travel' ); ?></div>
        </div>

        <div class="moga-db-stats__card moga-db-stats__card--success">
            <div class="moga-db-stats__value"><?php echo esc_html( number_format_i18n( (int) $stats->approved ) ); ?></div>
            <div class="moga-db-stats__label"><?php esc_html_e( 'Approved', 'moga-travel' ); ?></div>
        </div>

        <div class="moga-db-stats__card moga-db-stats__card--danger">
            <div class="moga-db-stats__value"><?php echo esc_html( number_format_i18n( (int) $stats->rejected ) ); ?></div>
            <div class="moga-db-stats__label"><?php esc_html_e( 'Rejected', 'moga-travel' ); ?></div>
        </div>

    </div>

    <?php // ── Toolbar ── ?>
    <div class="moga-db-toolbar">
        <form method="get" action="<?php echo esc_url( $current_url ); ?>"
              class="moga-db-toolbar__form" id="moga-va-filter-form">

            <input type="hidden" name="tab" value="vendors">
            <?php if ( $orderby !== 'submitted_at' ) : ?><input type="hidden" name="va_order" value="<?php echo esc_attr( $orderby ); ?>"><?php endif; ?>
            <?php if ( $order !== 'DESC' ) : ?><input type="hidden" name="va_dir" value="<?php echo esc_attr( $order ); ?>"><?php endif; ?>

            <div class="moga-db-toolbar__top">
                <div class="moga-db-toolbar__search">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none"
                         viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
                    </svg>
                    <input type="text" name="va_search"
                           value="<?php echo esc_attr( $filter_search ); ?>"
                           placeholder="<?php esc_attr_e( 'Search by name, email, or phone…', 'moga-travel' ); ?>"
                           class="moga-db-toolbar__search-input" autocomplete="off">
                    <span class="moga-db-toolbar__kbd">⌘K</span>
                </div>
                <div class="moga-db-toolbar__actions">
                    <button type="button"
                            class="moga-db-toolbar__filter-toggle"
                            id="moga-va-filter-toggle"
                            aria-expanded="<?php echo $active_filter_count > 0 ? 'true' : 'false'; ?>"
                            aria-controls="moga-va-filters">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none"
                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18M7 10h10M10 16h4"/>
                        </svg>
                        <?php esc_html_e( 'Filters', 'moga-travel' ); ?>
                        <?php if ( $active_filter_count > 0 ) : ?>
                            <span class="moga-db-toolbar__filter-badge"><?php echo esc_html( $active_filter_count ); ?></span>
                        <?php endif; ?>
                    </button>
                    <select name="va_per_page" class="moga-db-toolbar__per-page-select"
                            onchange="this.form.submit()">
                        <?php foreach ( array( 10, 20, 25, 50, 100 ) as $n ) : ?>
                            <option value="<?php echo esc_attr( $n ); ?>" <?php selected( $per_page, $n ); ?>>
                                <?php echo esc_html( $n ); ?> / <?php esc_html_e( 'page', 'moga-travel' ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php // Quick chips ?>
            <div class="moga-db-toolbar__quick">
                <span class="moga-db-toolbar__quick-label">
                    <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" fill="none"
                         viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                    <?php esc_html_e( 'Quick:', 'moga-travel' ); ?>
                </span>
                <?php
                $va_chips = array(
                    array( 'label' => __( 'All',          'moga-travel' ), 'dot' => '',        'active' => ( $filter_status === '' && $filter_type === '' ), 'url' => add_query_arg( array( 'tab' => 'vendors', 'va_chip' => '1' ), $dashboard_url ) ),
                    array( 'label' => __( 'Pending',      'moga-travel' ), 'dot' => '#f59e0b', 'active' => $filter_status === 'pending',  'url' => add_query_arg( array( 'tab' => 'vendors', 'va_status' => 'pending',  'va_chip' => '1' ), $dashboard_url ) ),
                    array( 'label' => __( 'Approved',     'moga-travel' ), 'dot' => '#10b981', 'active' => $filter_status === 'approved', 'url' => add_query_arg( array( 'tab' => 'vendors', 'va_status' => 'approved', 'va_chip' => '1' ), $dashboard_url ) ),
                    array( 'label' => __( 'Rejected',     'moga-travel' ), 'dot' => '#ef4444', 'active' => $filter_status === 'rejected', 'url' => add_query_arg( array( 'tab' => 'vendors', 'va_status' => 'rejected', 'va_chip' => '1' ), $dashboard_url ) ),
                    array( 'label' => __( 'Property Owners', 'moga-travel' ), 'dot' => '#3b82f6', 'active' => $filter_type === 'property_owner', 'url' => add_query_arg( array( 'tab' => 'vendors', 'va_type' => 'property_owner', 'va_chip' => '1' ), $dashboard_url ) ),
                    array( 'label' => __( 'Tour Organizers', 'moga-travel' ), 'dot' => '#8b5cf6', 'active' => $filter_type === 'tour_organizer', 'url' => add_query_arg( array( 'tab' => 'vendors', 'va_type' => 'tour_organizer', 'va_chip' => '1' ), $dashboard_url ) ),
                );
                foreach ( $va_chips as $chip ) : ?>
                    <a href="<?php echo esc_url( $chip['url'] ); ?>"
                       class="moga-db-toolbar__chip<?php echo $chip['active'] ? ' is-active' : ''; ?>">
                        <?php if ( $chip['dot'] ) : ?>
                            <span class="moga-db-toolbar__chip-dot" style="background:<?php echo esc_attr( $chip['dot'] ); ?>;"></span>
                        <?php endif; ?>
                        <?php echo esc_html( $chip['label'] ); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php // Filter panel ?>
            <div class="moga-db-toolbar__filters<?php echo $active_filter_count > 0 ? ' is-open' : ''; ?>"
                 id="moga-va-filters">
                <div class="moga-db-toolbar__filters-row">

                    <div class="moga-db-toolbar__filter-group">
                        <label for="moga-va-status"><?php esc_html_e( 'Status', 'moga-travel' ); ?></label>
                        <select name="va_status" id="moga-va-status" class="moga-db-toolbar__select">
                            <option value=""><?php esc_html_e( 'All Statuses', 'moga-travel' ); ?></option>
                            <?php foreach ( array(
                                'pending'  => __( 'Pending',  'moga-travel' ),
                                'approved' => __( 'Approved', 'moga-travel' ),
                                'rejected' => __( 'Rejected', 'moga-travel' ),
                            ) as $val => $label ) :
                                printf( '<option value="%s"%s>%s</option>', esc_attr( $val ), selected( $filter_status, $val, false ), esc_html( $label ) );
                            endforeach; ?>
                        </select>
                    </div>

                    <div class="moga-db-toolbar__filter-group">
                        <label for="moga-va-type"><?php esc_html_e( 'Vendor Type', 'moga-travel' ); ?></label>
                        <select name="va_type" id="moga-va-type" class="moga-db-toolbar__select">
                            <option value=""><?php esc_html_e( 'All Types', 'moga-travel' ); ?></option>
                            <?php foreach ( array(
                                'property_owner' => __( 'Property Owner',  'moga-travel' ),
                                'tour_organizer' => __( 'Tour Organizer',  'moga-travel' ),
                                'both'           => __( 'Both',            'moga-travel' ),
                            ) as $val => $label ) :
                                printf( '<option value="%s"%s>%s</option>', esc_attr( $val ), selected( $filter_type, $val, false ), esc_html( $label ) );
                            endforeach; ?>
                        </select>
                    </div>

                </div>
                <div class="moga-db-toolbar__filters-actions">
                    <a href="<?php echo esc_url( add_query_arg( 'tab', 'vendors', $dashboard_url ) ); ?>"
                       class="moga-db-toolbar__btn-clear">
                        <?php esc_html_e( 'Clear Filters', 'moga-travel' ); ?>
                    </a>
                    <button type="submit" class="moga-db-toolbar__btn-apply">
                        <?php esc_html_e( 'Apply Filters', 'moga-travel' ); ?>
                    </button>
                </div>
            </div>

        </form>
    </div>

    <?php // ── Results summary ── ?>
    <div class="moga-db-table-meta">
        <p class="moga-db-table-meta__count">
            <?php printf(
                esc_html( _n( 'Showing %s application', 'Showing %s applications', $total_rows, 'moga-travel' ) ),
                '<strong>' . esc_html( number_format_i18n( $total_rows ) ) . '</strong>'
            ); ?>
        </p>
        <span class="moga-db-table-meta__updated">
            <?php esc_html_e( 'Updated just now', 'moga-travel' ); ?>
            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="none"
                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
            </svg>
        </span>
    </div>

    <?php // ── Table ── ?>
    <div class="moga-db-table-wrap">
        <table class="moga-db-table" id="moga-va-table">
            <thead>
                <tr>
                    <th class="moga-db-table__th moga-db-table__th--sortable">
                        <a href="<?php echo esc_url( moga_va_sort_url( 'full_name', $orderby, $order, $current_url ) ); ?>">
                            <?php esc_html_e( 'Applicant', 'moga-travel' ); ?>
                            <?php echo moga_va_sort_icon( 'full_name', $orderby, $order ); // phpcs:ignore ?>
                        </a>
                    </th>
                    <th class="moga-db-table__th moga-db-table__th--sortable">
                        <a href="<?php echo esc_url( moga_va_sort_url( 'vendor_type', $orderby, $order, $current_url ) ); ?>">
                            <?php esc_html_e( 'Type', 'moga-travel' ); ?>
                            <?php echo moga_va_sort_icon( 'vendor_type', $orderby, $order ); // phpcs:ignore ?>
                        </a>
                    </th>
                    <th class="moga-db-table__th"><?php esc_html_e( 'Documents', 'moga-travel' ); ?></th>
                    <th class="moga-db-table__th moga-db-table__th--sortable">
                        <a href="<?php echo esc_url( moga_va_sort_url( 'status', $orderby, $order, $current_url ) ); ?>">
                            <?php esc_html_e( 'Status', 'moga-travel' ); ?>
                            <?php echo moga_va_sort_icon( 'status', $orderby, $order ); // phpcs:ignore ?>
                        </a>
                    </th>
                    <th class="moga-db-table__th moga-db-table__th--sortable">
                        <a href="<?php echo esc_url( moga_va_sort_url( 'submitted_at', $orderby, $order, $current_url ) ); ?>">
                            <?php esc_html_e( 'Submitted', 'moga-travel' ); ?>
                            <?php echo moga_va_sort_icon( 'submitted_at', $orderby, $order ); // phpcs:ignore ?>
                        </a>
                    </th>
                    <th class="moga-db-table__th moga-db-table__th--actions">
                        <?php esc_html_e( 'Actions', 'moga-travel' ); ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php if ( empty( $applications ) ) : ?>
                    <tr>
                        <td colspan="6" class="moga-db-table__empty">
                            <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                 stroke-width="1.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <p><?php esc_html_e( 'No vendor applications found.', 'moga-travel' ); ?></p>
                            <?php if ( $active_filter_count > 0 || $va_via_chip ) : ?>
                                <a href="<?php echo esc_url( add_query_arg( 'tab', 'vendors', $dashboard_url ) ); ?>"
                                   class="moga-btn moga-btn--ghost moga-btn--sm">
                                    <?php esc_html_e( 'Clear filters', 'moga-travel' ); ?>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else : ?>
                    <?php foreach ( $applications as $app ) :
                        $status_ui   = moga_va_status_ui( $app['status'] );
                        $type_label  = Moga_Vendor_Application::vendor_type_label( $app['vendor_type'] );
                        $acct_label  = Moga_Vendor_Application::account_type_label( $app['account_type'] );
                        $submitted   = $app['submitted_at']
                            ? date_i18n( get_option('date_format'), strtotime( $app['submitted_at'] ) )
                            : '—';
                        $id_front_url = $handler->get_document_url( $app['id_front'] );
                        $id_back_url  = $handler->get_document_url( $app['id_back'] );
                        $reg_doc_url  = $handler->get_document_url( $app['reg_doc'] );
                        $is_pending   = $app['status'] === 'pending';
                    ?>
                        <tr class="moga-db-table__row moga-va-row" id="moga-va-row-<?php echo esc_attr( $app['id'] ); ?>">

                            <td class="moga-db-table__td">
                                <div class="moga-va__applicant">
                                    <span class="moga-va__name"><?php echo esc_html( $app['full_name'] ); ?></span>
                                    <span class="moga-va__email"><?php echo esc_html( $app['user_email'] ?? '' ); ?></span>
                                    <?php if ( $app['company_name'] ) : ?>
                                        <span class="moga-va__company">
                                            <?php echo esc_html( $acct_label . ' · ' . $app['company_name'] ); ?>
                                        </span>
                                    <?php else : ?>
                                        <span class="moga-va__company"><?php echo esc_html( $acct_label ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( $app['phone'] ) : ?>
                                        <span class="moga-va__phone"><?php echo esc_html( $app['phone'] ); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="moga-db-table__td">
                                <span class="moga-va__type-badge"><?php echo esc_html( $type_label ); ?></span>
                            </td>

                            <td class="moga-db-table__td">
                                <div class="moga-va__docs">
                                    <?php if ( $id_front_url ) : ?>
                                        <a href="<?php echo esc_url( $id_front_url ); ?>"
                                           class="moga-va__doc-link" target="_blank" rel="noopener noreferrer"
                                           title="<?php esc_attr_e( 'ID Front', 'moga-travel' ); ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none"
                                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                      d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2"/>
                                            </svg>
                                            <?php esc_html_e( 'ID Front', 'moga-travel' ); ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ( $id_back_url ) : ?>
                                        <a href="<?php echo esc_url( $id_back_url ); ?>"
                                           class="moga-va__doc-link" target="_blank" rel="noopener noreferrer"
                                           title="<?php esc_attr_e( 'ID Back', 'moga-travel' ); ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none"
                                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                      d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2"/>
                                            </svg>
                                            <?php esc_html_e( 'ID Back', 'moga-travel' ); ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ( $reg_doc_url ) : ?>
                                        <a href="<?php echo esc_url( $reg_doc_url ); ?>"
                                           class="moga-va__doc-link" target="_blank" rel="noopener noreferrer"
                                           title="<?php esc_attr_e( 'Registration Document', 'moga-travel' ); ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none"
                                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                      d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                            <?php esc_html_e( 'Reg. Doc', 'moga-travel' ); ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ( ! $id_front_url && ! $id_back_url && ! $reg_doc_url ) : ?>
                                        <span class="moga-db-table__td--muted"><?php esc_html_e( 'No documents', 'moga-travel' ); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="moga-db-table__td">
                                <span class="moga-db-table__status-badge moga-db-table__status-badge--<?php echo esc_attr( $status_ui['class'] ); ?> moga-va__status-badge"
                                      id="moga-va-status-<?php echo esc_attr( $app['id'] ); ?>">
                                    <?php echo esc_html( $status_ui['label'] ); ?>
                                </span>
                                <?php if ( $app['reviewed_at'] ) : ?>
                                    <span class="moga-va__reviewed-at">
                                        <?php echo esc_html( date_i18n( get_option('date_format'), strtotime( $app['reviewed_at'] ) ) ); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="moga-db-table__td moga-db-table__td--created">
                                <?php echo esc_html( $submitted ); ?>
                            </td>

                            <td class="moga-db-table__td moga-db-table__td--actions">
                                <div class="moga-db-table__actions moga-va__actions">

                                    <?php if ( $is_pending ) : ?>

                                        <?php // Approve button ?>
                                        <button type="button"
                                                class="moga-db-table__action moga-db-table__action--confirm moga-va-approve-btn"
                                                data-id="<?php echo esc_attr( $app['id'] ); ?>"
                                                data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>"
                                                title="<?php esc_attr_e( 'Approve application', 'moga-travel' ); ?>"
                                                aria-label="<?php esc_attr_e( 'Approve application', 'moga-travel' ); ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none"
                                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </button>

                                        <?php // Reject button ?>
                                        <button type="button"
                                                class="moga-db-table__action moga-db-table__action--cancel moga-va-reject-btn"
                                                data-id="<?php echo esc_attr( $app['id'] ); ?>"
                                                data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>"
                                                title="<?php esc_attr_e( 'Reject application', 'moga-travel' ); ?>"
                                                aria-label="<?php esc_attr_e( 'Reject application', 'moga-travel' ); ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none"
                                                 viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </button>

                                    <?php endif; ?>

                                    <?php // Notes toggle ?>
                                    <button type="button"
                                            class="moga-db-table__action moga-db-table__action--edit moga-va-notes-toggle"
                                            data-id="<?php echo esc_attr( $app['id'] ); ?>"
                                            title="<?php esc_attr_e( 'Admin notes', 'moga-travel' ); ?>"
                                            aria-label="<?php esc_attr_e( 'Toggle admin notes', 'moga-travel' ); ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none"
                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </button>

                                </div>
                            </td>

                        </tr>

                        <?php // Notes expandable row ?>
                        <tr class="moga-va-notes-row" id="moga-va-notes-row-<?php echo esc_attr( $app['id'] ); ?>" style="display:none;">
                            <td colspan="6" class="moga-va-notes-cell">
                                <div class="moga-va-notes-wrap">
                                    <label class="moga-va-notes-label" for="moga-va-notes-<?php echo esc_attr( $app['id'] ); ?>">
                                        <?php esc_html_e( 'Admin Notes', 'moga-travel' ); ?>
                                    </label>
                                    <textarea id="moga-va-notes-<?php echo esc_attr( $app['id'] ); ?>"
                                              class="moga-va-notes-textarea"
                                              rows="3"
                                              placeholder="<?php esc_attr_e( 'Add internal notes about this application…', 'moga-travel' ); ?>"
                                              data-id="<?php echo esc_attr( $app['id'] ); ?>"
                                              data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>"><?php echo esc_textarea( $app['admin_notes'] ?? '' ); ?></textarea>
                                    <div class="moga-va-notes-actions">
                                        <button type="button"
                                                class="moga-db-toolbar__btn-apply moga-va-notes-save"
                                                data-id="<?php echo esc_attr( $app['id'] ); ?>"
                                                data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>">
                                            <?php esc_html_e( 'Save Notes', 'moga-travel' ); ?>
                                        </button>
                                        <span class="moga-va-notes-feedback" id="moga-va-notes-fb-<?php echo esc_attr( $app['id'] ); ?>"></span>
                                    </div>
                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php // ── Pagination ── ?>
    <?php if ( $total_pages > 1 ) : ?>
        <nav class="moga-db-pagination"
             aria-label="<?php esc_attr_e( 'Vendors pagination', 'moga-travel' ); ?>">
            <?php
            $pagination_args = array_filter( array(
                'tab'          => 'vendors',
                'va_status'    => $filter_status,
                'va_type'      => $filter_type,
                'va_search'    => $filter_search,
                'va_order'     => $orderby !== 'submitted_at' ? $orderby : '',
                'va_dir'       => $order !== 'DESC' ? $order : '',
                'va_per_page'  => $per_page !== 20 ? $per_page : '',
            ) );
            $page_base = add_query_arg( $pagination_args, $dashboard_url );

            if ( $paged > 1 ) :
                echo '<a href="' . esc_url( add_query_arg( 'va_paged', $paged - 1, $page_base ) ) . '" class="moga-db-pagination__btn"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg></a>';
            endif;

            $start = max( 1, $paged - 3 );
            $end   = min( $total_pages, $paged + 3 );

            if ( $start > 1 ) {
                echo '<a href="' . esc_url( add_query_arg( 'va_paged', 1, $page_base ) ) . '" class="moga-db-pagination__btn">1</a>';
                if ( $start > 2 ) echo '<span class="moga-db-pagination__ellipsis">…</span>';
            }
            for ( $i = $start; $i <= $end; $i++ ) :
                printf(
                    '<a href="%s" class="moga-db-pagination__btn%s"%s>%d</a>',
                    esc_url( add_query_arg( 'va_paged', $i, $page_base ) ),
                    $i === $paged ? ' is-active' : '',
                    $i === $paged ? ' aria-current="page"' : '',
                    $i
                );
            endfor;
            if ( $end < $total_pages ) {
                if ( $end < $total_pages - 1 ) echo '<span class="moga-db-pagination__ellipsis">…</span>';
                echo '<a href="' . esc_url( add_query_arg( 'va_paged', $total_pages, $page_base ) ) . '" class="moga-db-pagination__btn">' . esc_html( $total_pages ) . '</a>';
            }
            if ( $paged < $total_pages ) :
                echo '<a href="' . esc_url( add_query_arg( 'va_paged', $paged + 1, $page_base ) ) . '" class="moga-db-pagination__btn"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></a>';
            endif;
            ?>
            <span class="moga-db-pagination__info">
                <?php printf(
                    esc_html__( 'Page %1$s of %2$s', 'moga-travel' ),
                    '<strong>' . esc_html( $paged ) . '</strong>',
                    '<strong>' . esc_html( $total_pages ) . '</strong>'
                ); ?>
            </span>
        </nav>
    <?php endif; ?>

</div><?php // .moga-db-vendors ?>
