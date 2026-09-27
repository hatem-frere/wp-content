<?php
/**
 * Vendor Application Handler
 *
 * Manages the full lifecycle of vendor applications:
 *   - Fetching applications with filters
 *   - Approving applications (assigns vendor role + sends email)
 *   - Rejecting applications (sends email)
 *   - Storing admin notes
 *
 * DB table: mg_moga_vendor_applications
 * Columns: id, user_id, account_type, vendor_type, full_name,
 *          company_name, phone, description, national_id_no,
 *          reg_number, id_front, id_back, reg_doc, status,
 *          admin_notes, submitted_at, reviewed_at, reviewed_by
 *
 * @package    MogaTravelCore
 * @subpackage MogaTravelCore/includes/classes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Moga_Vendor_Application
 */
class Moga_Vendor_Application {

    /** @var string Full table name including WP prefix. */
    private $table;

    /**
     * @since 1.0.0
     */
    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'moga_vendor_applications';
    }


    // ============================================================
    // READ
    // ============================================================

    /**
     * Get a single application by ID.
     *
     * @since  1.0.0
     * @param  int $id Application ID.
     * @return array|null Application row or null.
     */
    public function get( $id ) {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", absint( $id ) ),
            ARRAY_A
        );
    }

    /**
     * Get applications with optional filters and pagination.
     *
     * @since  1.0.0
     * @param  array $args {
     *     @type string $status     'pending'|'approved'|'rejected'|'' (all)
     *     @type string $vendor_type 'property_owner'|'tour_organizer'|'both'|''
     *     @type string $search     Search in full_name, company_name, phone
     *     @type string $orderby    Column name. Default 'submitted_at'.
     *     @type string $order      'ASC'|'DESC'. Default 'DESC'.
     *     @type int    $per_page   Rows per page. Default 20.
     *     @type int    $paged      Page number. Default 1.
     * }
     * @return array { rows: array, total: int }
     */
    public function get_applications( $args = array() ) {
        global $wpdb;

        $defaults = array(
            'status'      => '',
            'vendor_type' => '',
            'search'      => '',
            'orderby'     => 'submitted_at',
            'order'       => 'DESC',
            'per_page'    => 20,
            'paged'       => 1,
        );
        $args = wp_parse_args( $args, $defaults );

        // Whitelist orderby.
        $allowed_orderby = array( 'submitted_at', 'reviewed_at', 'full_name', 'status', 'vendor_type' );
        if ( ! in_array( $args['orderby'], $allowed_orderby, true ) ) {
            $args['orderby'] = 'submitted_at';
        }
        $order = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

        $where  = array( '1=1' );
        $params = array();

        if ( $args['status'] !== '' ) {
            $where[]  = 'a.status = %s';
            $params[] = $args['status'];
        }

        if ( $args['vendor_type'] !== '' ) {
            $where[]  = 'a.vendor_type = %s';
            $params[] = $args['vendor_type'];
        }

        if ( $args['search'] !== '' ) {
            $like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where[]  = '( a.full_name LIKE %s OR a.company_name LIKE %s OR a.phone LIKE %s OR u.user_email LIKE %s )';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $where_sql = implode( ' AND ', $where );
        $per_page  = max( 1, (int) $args['per_page'] );
        $offset    = ( max( 1, (int) $args['paged'] ) - 1 ) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM {$this->table} a
                      LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
                      WHERE {$where_sql}";

        $total = (int) ( empty( $params )
            ? $wpdb->get_var( $count_sql )
            : $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore
        );

        $data_sql = "SELECT a.*, u.user_email, u.display_name AS wp_display_name
                     FROM {$this->table} a
                     LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
                     WHERE {$where_sql}
                     ORDER BY a.{$args['orderby']} {$order}
                     LIMIT %d OFFSET %d";

        $params_with_limit = array_merge( $params, array( $per_page, $offset ) );

        $rows = empty( $params )
            ? $wpdb->get_results(
                "SELECT a.*, u.user_email, u.display_name AS wp_display_name
                 FROM {$this->table} a
                 LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
                 WHERE {$where_sql}
                 ORDER BY a.{$args['orderby']} {$order}
                 LIMIT {$per_page} OFFSET {$offset}",
                ARRAY_A
              )
            : $wpdb->get_results(
                $wpdb->prepare( $data_sql, $params_with_limit ), // phpcs:ignore
                ARRAY_A
              );

        return array(
            'rows'  => $rows ?: array(),
            'total' => $total,
        );
    }

    /**
     * Get stat counts for the dashboard.
     *
     * @since  1.0.0
     * @return object { total, pending, approved, rejected }
     */
    public function get_stats() {
        global $wpdb;
        return $wpdb->get_row(
            "SELECT
                COUNT(*)                          AS total,
                SUM( status = 'pending'  )        AS pending,
                SUM( status = 'approved' )        AS approved,
                SUM( status = 'rejected' )        AS rejected
             FROM {$this->table}"
        );
    }


    // ============================================================
    // APPROVE / REJECT
    // ============================================================

    /**
     * Approve a vendor application.
     * Assigns the appropriate WP capabilities based on vendor_type,
     * fires notification hook, and logs review metadata.
     *
     * @since  1.0.0
     * @param  int    $application_id Application ID.
     * @param  string $admin_notes    Optional notes from admin.
     * @return true|WP_Error
     */
    public function approve( $application_id, $admin_notes = '' ) {
        global $wpdb;

        $app = $this->get( $application_id );
        if ( ! $app ) {
            return new WP_Error( 'not_found', __( 'Application not found.', 'moga-travel-core' ) );
        }

        if ( $app['status'] !== 'pending' ) {
            return new WP_Error( 'already_reviewed', __( 'This application has already been reviewed.', 'moga-travel-core' ) );
        }

        // Assign capabilities to the user.
        $user = get_userdata( (int) $app['user_id'] );
        if ( ! $user ) {
            return new WP_Error( 'user_not_found', __( 'User account not found.', 'moga-travel-core' ) );
        }

        $vendor_type = $app['vendor_type'];
        if ( in_array( $vendor_type, array( 'property_owner', 'both' ), true ) ) {
            $user->add_cap( 'edit_moga_properties' );
            $user->add_cap( 'read_moga_properties' );
        }
        if ( in_array( $vendor_type, array( 'tour_organizer', 'both' ), true ) ) {
            $user->add_cap( 'edit_moga_tours' );
            $user->add_cap( 'read_moga_tours' );
        }

        // Update application status.
        $updated = $wpdb->update(
            $this->table,
            array(
                'status'      => 'approved',
                'admin_notes' => sanitize_textarea_field( $admin_notes ),
                'reviewed_at' => current_time( 'mysql' ),
                'reviewed_by' => get_current_user_id(),
            ),
            array( 'id' => absint( $application_id ) ),
            array( '%s', '%s', '%s', '%d' ),
            array( '%d' )
        );

        if ( false === $updated ) {
            return new WP_Error( 'db_error', __( 'Could not update application status.', 'moga-travel-core' ) );
        }

        // Fire notification hook.
        do_action( 'moga_vendor_approved', (int) $app['user_id'] );

        return true;
    }

    /**
     * Reject a vendor application.
     *
     * @since  1.0.0
     * @param  int    $application_id Application ID.
     * @param  string $admin_notes    Reason for rejection (shown to admin only).
     * @return true|WP_Error
     */
    public function reject( $application_id, $admin_notes = '' ) {
        global $wpdb;

        $app = $this->get( $application_id );
        if ( ! $app ) {
            return new WP_Error( 'not_found', __( 'Application not found.', 'moga-travel-core' ) );
        }

        if ( $app['status'] !== 'pending' ) {
            return new WP_Error( 'already_reviewed', __( 'This application has already been reviewed.', 'moga-travel-core' ) );
        }

        $updated = $wpdb->update(
            $this->table,
            array(
                'status'      => 'rejected',
                'admin_notes' => sanitize_textarea_field( $admin_notes ),
                'reviewed_at' => current_time( 'mysql' ),
                'reviewed_by' => get_current_user_id(),
            ),
            array( 'id' => absint( $application_id ) ),
            array( '%s', '%s', '%s', '%d' ),
            array( '%d' )
        );

        if ( false === $updated ) {
            return new WP_Error( 'db_error', __( 'Could not update application status.', 'moga-travel-core' ) );
        }

        // Fire notification hook.
        do_action( 'moga_vendor_rejected', (int) $app['user_id'] );

        return true;
    }

    /**
     * Save admin notes without changing status.
     *
     * @since  1.0.0
     * @param  int    $application_id Application ID.
     * @param  string $notes          Notes text.
     * @return true|WP_Error
     */
    public function save_notes( $application_id, $notes ) {
        global $wpdb;

        $updated = $wpdb->update(
            $this->table,
            array( 'admin_notes' => sanitize_textarea_field( $notes ) ),
            array( 'id' => absint( $application_id ) ),
            array( '%s' ),
            array( '%d' )
        );

        return false !== $updated
            ? true
            : new WP_Error( 'db_error', __( 'Could not save notes.', 'moga-travel-core' ) );
    }


    // ============================================================
    // DOCUMENT HELPERS
    // ============================================================

    /**
     * Get the URL of an uploaded document by attachment ID.
     *
     * @since  1.0.0
     * @param  int $attachment_id WP attachment ID.
     * @return string|null URL or null if not found.
     */
    public function get_document_url( $attachment_id ) {
        if ( ! $attachment_id ) return null;
        $url = wp_get_attachment_url( absint( $attachment_id ) );
        return $url ?: null;
    }

    /**
     * Get a human-readable label for vendor_type.
     *
     * @since  1.0.0
     * @param  string $vendor_type Enum value.
     * @return string
     */
    public static function vendor_type_label( $vendor_type ) {
        $labels = array(
            'property_owner'  => __( 'Property Owner',             'moga-travel-core' ),
            'tour_organizer'  => __( 'Tour Organizer',             'moga-travel-core' ),
            'both'            => __( 'Property Owner + Tour Organizer', 'moga-travel-core' ),
        );
        return $labels[ $vendor_type ] ?? ucfirst( str_replace( '_', ' ', $vendor_type ) );
    }

    /**
     * Get a human-readable label for account_type.
     *
     * @since  1.0.0
     * @param  string $account_type Enum value.
     * @return string
     */
    public static function account_type_label( $account_type ) {
        $labels = array(
            'individual' => __( 'Individual', 'moga-travel-core' ),
            'company'    => __( 'Company',    'moga-travel-core' ),
        );
        return $labels[ $account_type ] ?? ucfirst( $account_type );
    }
}
