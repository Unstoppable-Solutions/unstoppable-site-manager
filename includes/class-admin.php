<?php
/**
 * Admin screens: site grid, add site, site detail, settings.
 */

defined( 'ABSPATH' ) || exit;

final class USMD_Admin {

	const SLUG = 'unstoppable-site-manager';

	const SSL_WARN_DAYS = 14;

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_menu_branding' ) );
		add_action( 'admin_post_usmd_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_usmd_reconnect', array( __CLASS__, 'handle_reconnect' ) );
		add_action( 'admin_post_usmd_settings', array( __CLASS__, 'handle_settings' ) );
	}

	public static function menu() {
		// Default: WordPress places it after other plugins' menus. Opt-in: just below Comments.
		$position = ! empty( self::settings()['menu_high'] ) ? 26 : null;
		add_menu_page( __( 'Unstoppable Site Manager', 'unstoppable-site-manager' ), __( 'Unstoppable Site Manager', 'unstoppable-site-manager' ), USMD_Security::CAP, self::SLUG, array( __CLASS__, 'route' ), 'dashicons-networking', $position );
		add_submenu_page( self::SLUG, __( 'Sites', 'unstoppable-site-manager' ), __( 'Sites', 'unstoppable-site-manager' ), USMD_Security::CAP, self::SLUG, array( __CLASS__, 'route' ) );
		add_submenu_page( self::SLUG, __( 'Clients', 'unstoppable-site-manager' ), __( 'Clients', 'unstoppable-site-manager' ), USMD_Security::CAP, 'usmd-clients', array( 'USMD_Clients', 'page' ) );
		add_submenu_page( self::SLUG, __( 'Add Site', 'unstoppable-site-manager' ), __( 'Add Site', 'unstoppable-site-manager' ), USMD_Security::CAP, 'usmd-add', array( __CLASS__, 'page_add' ) );
		add_submenu_page( self::SLUG, __( 'Client reports', 'unstoppable-site-manager' ), __( 'Reports', 'unstoppable-site-manager' ), USMD_Security::CAP, 'usmd-reports', array( __CLASS__, 'page_reports' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'unstoppable-site-manager' ), __( 'Settings', 'unstoppable-site-manager' ), USMD_Security::CAP, 'usmd-settings', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Gold menu item. Loaded on every admin screen because the menu appears on
	 * every admin screen; it is a handful of colour rules and nothing else.
	 */
	public static function enqueue_menu_branding() {
		wp_enqueue_style( 'usmd-admin-menu', USMD_URL . 'assets/css/admin-menu.css', array(), USMD_VERSION );
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'usmd-admin', USMD_URL . 'assets/admin.css', array(), USMD_VERSION );
		if ( false !== strpos( $hook, 'usmd-settings' ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media(); // Media Library picker for the logo.
		}
		if ( USMD_Report::is_report_screen() ) {
			wp_add_inline_style( 'usmd-admin', USMD_Report::accent_css() ); // Built from a sanitised hex colour in Settings.
		}
		wp_enqueue_script( 'usmd-admin', USMD_URL . 'assets/admin.js', array(), USMD_VERSION, true );
		wp_localize_script(
			'usmd-admin',
			'USMD',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'usmd' ),
				'grid'  => admin_url( 'admin.php?page=unstoppable-site-manager' ),
				'i18n'  => array(
					'expired'     => __( 'Your WordPress login has expired. Reload this page and sign in again.', 'unstoppable-site-manager' ),
					'reload'      => __( 'Reload page', 'unstoppable-site-manager' ),
					'signingIn'   => __( 'Signing in…', 'unstoppable-site-manager' ),
					/* translators: %s: site name. */
					'signingInTo' => __( 'Signing in to %s…', 'unstoppable-site-manager' ),
					/* translators: 1: site name, 2: username. */
					'signedIn'    => __( 'Opened %1$s signed in as %2$s.', 'unstoppable-site-manager' ),
					/* translators: %s: error message. */
					'loginFailed' => __( 'Could not sign in automatically: %s Opened the normal login page instead.', 'unstoppable-site-manager' ),
					'popup'       => __( 'Your browser blocked the new tab. Allow pop-ups for this dashboard, or Ctrl/Cmd-click WP Admin to open the normal login page.', 'unstoppable-site-manager' ),
					'logoTitle'   => __( 'Choose your logo', 'unstoppable-site-manager' ),
					/* translators: %s: name of the permission. */
					'secOffAsk'   => __( 'Switch off "%s" for this site? Only an administrator of the site can switch it back on, in its own wp-admin.', 'unstoppable-site-manager' ),
					'secLockAsk'  => __( 'Lock this site to the address this dashboard\'s requests come from? Only an administrator of the site can remove the lock, in its own wp-admin.', 'unstoppable-site-manager' ),
					/* translators: %s: number of sites. */
					'secLockAll'  => __( 'Lock %s sites to the address this dashboard\'s requests come from? Only an administrator of each site can remove its lock, in its own wp-admin. If the dashboard later moves to a new server, you will need to add its new address on each site.', 'unstoppable-site-manager' ),
					/* translators: 1: position, 2: total, 3: site name. */
					'secLocking'  => __( 'Locking %1$s of %2$s: %3$s…', 'unstoppable-site-manager' ),
					/* translators: 1: sites locked, 2: sites failed. */
					'secDone'     => __( 'Done: %1$s locked, %2$s failed.', 'unstoppable-site-manager' ),
					'secNone'     => __( 'Every site that can be locked already is.', 'unstoppable-site-manager' ),
					'workDelete'  => __( 'Delete this task from the report?', 'unstoppable-site-manager' ),
					'logoButton'  => __( 'Use this logo', 'unstoppable-site-manager' ),
					'logoOk'      => __( 'Logo found. Save to use it on reports.', 'unstoppable-site-manager' ),
					'logoBad'     => __( 'This address doesn\'t load as an image, so reports will show your agency name instead. Use "Choose from Media Library", or the address of the image file itself (ending in .png, .jpg, .webp or .svg), not its attachment page.', 'unstoppable-site-manager' ),
					'logoInsecure' => __( 'This logo address starts with http:// while your dashboard uses https://, so browsers may block it. Use the https:// address.', 'unstoppable-site-manager' ),
				),
			)
		);
	}

	public static function settings() {
		$s = get_option( 'usmd_settings' );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'agency_name'  => get_bloginfo( 'name' ),
				'logo_url'     => '',
				'report_brand' => 'logo',
				'report_intro'   => 'Here is a summary of the care and maintenance performed on your website this month.',
				'report_color'   => '#1e5aa8',
				'report_contact' => '',
				'vuln_scan'      => 0,
				'report_day'        => 1,
				'report_subject'    => '{site}: Website Care Report for {month}',
				'report_from_name'  => '',
				'report_from_email' => '',
				'report_reply_to'   => '',
				'report_bcc_me'     => 1,
				'report_time'       => 0, // Show time spent on work notes in client reports.
				'report_hide'       => array(), // Report parts switched off (keys of USMD_Report::parts()).
				'agency_email'      => '',
				'thumb_provider' => 'off', // Opt-in: a screenshot service receives each client site's address.
				'thumb_template' => '',
				'footer_text'    => '', // Admin footer branding on client sites; empty = off.
				'footer_url'     => '',
				'connector_name' => '', // How the connector is listed in client sites' plugin list; empty = its own name.
				'bg_check'       => 'daily', // Fresh update check of every site in the background: daily, 6h or off.
				'digest'         => 0,       // Daily "needs attention" email: opt-in.
				'digest_email'   => '',
				'digest_hour'    => 7,
				'uptime'         => '5',  // Minutes between uptime checks: 5, 15, 30 or off.
				'uptime_alerts'  => 1,
				'uptime_grace'   => 10,   // Minutes of failing before a site counts as down.
				'expiry_alerts'  => 1,    // SSL (and domain, when on) renewal emails.
				'domain_check'   => 0,    // Opt-in: domain names are looked up at rdap.org.
				'menu_high'      => 0,    // Opt-in: menu just below Comments.
				'admin_bar'      => 1,    // "Site Manager" in the top toolbar.
				'speed_check'    => 0,    // Opt-in: home page addresses go to Google PageSpeed Insights.
				'speed_key'      => '',   // Google API key for PageSpeed Insights.
			)
		);
	}

	/**
	 * Your email: test copies, blind copies, and the default From and Reply-To.
	 * Falls back to this WordPress site's admin email when not set.
	 */
	public static function agency_email() {
		$e = (string) self::settings()['agency_email'];
		return is_email( $e ) ? $e : (string) get_option( 'admin_email' );
	}

	public static function site_url( $id, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'unstoppable-site-manager', 'site' => (int) $id ), $args ), admin_url( 'admin.php' ) );
	}

	public static function ago( $gmt ) {
		return $gmt ? human_time_diff( strtotime( $gmt . ' UTC' ) ) . ' ago' : 'never';
	}

	/**
	 * A short card label for a sync error. Only "could not reach the site" means
	 * offline: an HTTP 401/403 means the site is up but refused the dashboard
	 * (usually a firewall), and anything else is a sync problem.
	 */
	public static function error_label( $error ) {
		$error = (string) $error;
		if ( preg_match( '/\bHTTP (401|403|406|429)\b/', $error ) ) {
			return __( 'Blocked', 'unstoppable-site-manager' );
		}
		if ( 0 === strpos( $error, 'Could not reach the site' ) ) {
			return __( 'Offline', 'unstoppable-site-manager' );
		}
		return __( "Can't sync", 'unstoppable-site-manager' );
	}

	/* ---------- routing ---------- */

	public static function route() {
		$id = isset( $_GET['site'] ) ? absint( $_GET['site'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id ) {
			if ( isset( $_GET['view'] ) && 'groups' === $_GET['view'] ) { // phpcs:ignore WordPress.Security.NonceVerification
				USMD_Groups::page();
				return;
			}
			self::page_grid();
			return;
		}
		$site = USMD_Sites::get( $id );
		if ( ! $site ) {
			echo '<div class="wrap"><h1>Site not found</h1><p><a href="' . esc_url( admin_url( 'admin.php?page=unstoppable-site-manager' ) ) . '">Back to sites</a></p></div>';
			return;
		}
		if ( isset( $_GET['view'] ) && 'report' === $_GET['view'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			USMD_Report::render( $site, isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		self::page_site( $site );
	}

	/* ---------- grid ---------- */

	public static function card_html( $site ) {
		if ( ! $site ) {
			return '';
		}
		$host    = wp_parse_url( $site->url, PHP_URL_HOST );
		$ssl     = null === $site->ssl_days ? null : (int) $site->ssl_days;
		$https   = 0 === strpos( $site->url, 'https://' );
		$stale   = ! $site->last_seen || ( time() - strtotime( $site->last_seen . ' UTC' ) ) > DAY_IN_SECONDS;
		$problem = $site->last_error || $stale || USMD_Monitor::is_down( $site->id );
		$ssl_bad = ! $https || ( null !== $ssl && $ssl < self::SSL_WARN_DAYS );

		$thumb     = USMD_Thumbs::url( $site );
		$thumb_due = USMD_Thumbs::browser_mode() && USMD_Thumbs::is_due( $site );
		$initial   = strtoupper( substr( (string) preg_replace( '/^www\./', '', (string) $host ), 0, 1 ) );
		$link      = self::site_url( $site->id );
		$vulns     = USMD_Vulns::enabled() ? USMD_Vulns::count( $site->id ) : 0;
		$conn_ver  = USMD_Sites::connector_version( $site );
		$conn_old  = USMD_Sites::connector_state( $site );
		$clients   = USMD_Clients::names();
		$client    = ( $site->client_id && isset( $clients[ (int) $site->client_id ] ) ) ? $clients[ (int) $site->client_id ] : '';
		$group     = USMD_Groups::get( isset( $site->group_id ) ? $site->group_id : 0 );
		// The group tag is only needed where the section heading doesn't already say it.
		$show_grp  = $group && ( ! empty( $site->starred ) || 'group' !== USMD_Groups::group_by() );

		ob_start();
		?>
		<div class="usmd-card<?php echo $problem ? ' is-problem' : ''; ?><?php echo ! empty( $site->starred ) ? ' is-starred' : ''; ?>"
			data-id="<?php echo (int) $site->id; ?>"
			data-starred="<?php echo ! empty( $site->starred ) ? 1 : 0; ?>"
			data-has-thumb="<?php echo $thumb ? 1 : 0; ?>"
			data-name="<?php echo esc_attr( strtolower( $site->name ) ); ?>"
			data-updates="<?php echo (int) $site->updates; ?>"
			data-problem="<?php echo $problem ? 1 : 0; ?>"
			data-ssl="<?php echo $ssl_bad ? 1 : 0; ?>"
			data-plugin-updates="<?php echo (int) $site->plugin_updates; ?>"
			data-theme-updates="<?php echo (int) $site->theme_updates; ?>"
			data-core-update="<?php echo $site->core_update ? 1 : 0; ?>"
			data-connector="<?php echo esc_attr( $conn_old ); ?>"
			data-vulns="<?php echo (int) $vulns; ?>"
			data-client="<?php echo $client ? (int) $site->client_id : 0; ?>"
			data-group="<?php echo $group ? (int) $site->group_id : 0; ?>"
			data-section="<?php echo esc_attr( USMD_Groups::section_of( $site ) ); ?>"
			data-search="<?php echo esc_attr( strtolower( $site->name . ' ' . $site->url . ' ' . $client . ( $group ? ' ' . $group['name'] : '' ) ) ); ?>"
			<?php if ( USMD_Thumbs::browser_mode() ) : ?>
				data-thumb-src="<?php echo esc_url( USMD_Thumbs::mshots_url( $site->url ) ); ?>"
				data-thumb-fresh="<?php echo esc_url( USMD_Thumbs::mshots_fresh_url( $site->url ) ); ?>"
				data-thumb-due="<?php echo $thumb_due ? 1 : 0; ?>"
			<?php endif; ?>>
			<button type="button" class="usmd-star" data-site="<?php echo (int) $site->id; ?>"
				aria-pressed="<?php echo ! empty( $site->starred ) ? 'true' : 'false'; ?>"
				title="<?php echo ! empty( $site->starred ) ? esc_attr__( 'Unstar: remove from the top', 'unstoppable-site-manager' ) : esc_attr__( 'Star: pin to the top', 'unstoppable-site-manager' ); ?>">
				<span aria-hidden="true">★</span><span class="screen-reader-text"><?php esc_html_e( 'Star this site', 'unstoppable-site-manager' ); ?></span>
			</button>
			<label class="usmd-pick">
				<input type="checkbox" class="usmd-pick-box" value="<?php echo (int) $site->id; ?>">
				<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: site name. */ __( 'Select %s', 'unstoppable-site-manager' ), $site->name ) ); ?></span>
			</label>
			<?php if ( 'off' !== USMD_Thumbs::provider() ) : ?>
				<button type="button" class="usmd-retake<?php echo $thumb ? '' : ' is-missing'; ?>" data-site="<?php echo (int) $site->id; ?>" title="<?php esc_attr_e( 'Retake screenshot', 'unstoppable-site-manager' ); ?>">
					<span aria-hidden="true">↻</span><span class="screen-reader-text"><?php esc_html_e( 'Retake screenshot', 'unstoppable-site-manager' ); ?></span>
				</button>
			<?php endif; ?>
			<a class="usmd-card-thumb" href="<?php echo esc_url( $link ); ?>" tabindex="-1" aria-hidden="true"
				<?php echo $site->thumb_error ? 'title="' . esc_attr( 'Screenshot: ' . $site->thumb_error ) . '"' : ''; ?>>
				<?php if ( $thumb ) : ?>
					<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" width="800" height="600">
				<?php else : ?>
					<span class="usmd-thumb-empty"><?php echo esc_html( $initial ); ?></span>
				<?php endif; ?>
				<span class="usmd-thumb-status" hidden></span>
			</a>
			<div class="usmd-card-body">
				<div class="usmd-card-head">
					<a class="usmd-card-name" href="<?php echo esc_url( $link ); ?>" title="<?php echo esc_attr( $site->name ); ?>"><?php echo esc_html( $site->name ); ?></a>
					<?php if ( ! $site->last_seen ) : ?>
						<span class="usmd-pill usmd-pill-bad">No data</span>
					<?php elseif ( $site->last_error ) : ?>
						<span class="usmd-pill usmd-pill-bad" title="<?php echo esc_attr( $site->last_error ); ?>"><?php echo esc_html( self::error_label( $site->last_error ) ); ?></span>
					<?php elseif ( $site->updates ) : ?>
						<span class="usmd-pill usmd-pill-warn" title="<?php echo esc_attr( sprintf( '%d plugin, %d theme%s', $site->plugin_updates, $site->theme_updates, $site->core_update ? ', WordPress core' : '' ) ); ?>"><?php echo (int) $site->updates; ?></span>
					<?php else : ?>
						<span class="usmd-pill usmd-pill-ok" title="Up to date">✓</span>
					<?php endif; ?>
				</div>
				<a class="usmd-card-url" href="<?php echo esc_url( $site->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $host ); ?></a>
				<?php if ( $client ) : ?>
					<span class="usmd-card-client" title="<?php esc_attr_e( 'Client', 'unstoppable-site-manager' ); ?>"><?php echo esc_html( $client ); ?></span>
				<?php endif; ?>
				<?php if ( $show_grp ) : ?>
					<span class="usmd-group-tag" title="<?php esc_attr_e( 'Group', 'unstoppable-site-manager' ); ?>"><?php echo USMD_Groups::dot( $group['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in dot(). ?><?php echo esc_html( $group['name'] ); ?></span>
				<?php endif; ?>
				<?php echo USMD_Monitor::pill( $site ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in pill(). ?>
				<?php echo USMD_Maintenance::pill( $site ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in pill(). ?>
				<?php echo USMD_Content::pill( $site ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in pill(). ?>
				<ul class="usmd-card-meta">
					<li>WP <?php echo esc_html( $site->wp_version ? $site->wp_version : '?' ); ?></li>
					<li>PHP <?php echo esc_html( $site->php_version ? $site->php_version : '?' ); ?></li>
					<li class="<?php echo $ssl_bad ? 'is-bad' : ''; ?>">
						<?php
						if ( ! $https ) {
							echo 'No SSL';
						} elseif ( null === $ssl ) {
							echo 'SSL ?';
						} else {
							echo esc_html( $ssl < 0 ? 'SSL expired' : 'SSL ' . $ssl . 'd' );
						}
						?>
					</li>
					<?php echo USMD_Speed::card_item( $site ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in card_item(). ?>
					<li class="<?php echo $stale ? 'is-bad' : ''; ?>" title="Last report from the site"><?php echo esc_html( self::ago( $site->last_seen ) ); ?></li>
				</ul>
				<?php if ( $site->last_error ) : ?>
					<p class="usmd-card-error" title="<?php echo esc_attr( $site->last_error ); ?>"><?php echo esc_html( $site->last_error ); ?></p>
				<?php endif; ?>
				<?php if ( $vulns ) : ?>
					<p class="usmd-card-vuln is-<?php echo esc_attr( USMD_Vulns::worst( $site->id ) ); ?>"><a href="<?php echo esc_url( $link . '#usmd-security' ); ?>">
						<?php
						/* translators: %d: number of plugins, themes or WordPress with known vulnerabilities. */
						echo esc_html( sprintf( _n( '%d known vulnerability', '%d items with known vulnerabilities', $vulns, 'unstoppable-site-manager' ), $vulns ) );
						?>
					</a></p>
				<?php endif; ?>
				<?php self::connector_notice( $site, $conn_ver, $conn_old, 'card' ); ?>
				<div class="usmd-card-actions">
					<button type="button" class="button button-small usmd-act" data-act="refresh" data-site="<?php echo (int) $site->id; ?>" title="Check this site now">Refresh</button>
					<button type="button" class="button button-small button-primary usmd-act" data-act="update" data-site="<?php echo (int) $site->id; ?>" <?php disabled( ! $site->updates ); ?> title="Install all available updates">Update</button>
					<a class="button button-small usmd-card-admin usmd-login" data-site="<?php echo (int) $site->id; ?>" href="<?php echo esc_url( trailingslashit( $site->url ) . 'wp-admin/' ); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Open WP Admin in a new tab, already signed in', 'unstoppable-site-manager' ); ?>"><span class="dashicons dashicons-wordpress-alt" aria-hidden="true"></span><?php esc_html_e( 'Admin', 'unstoppable-site-manager' ); ?></a>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * "Connector 0.1 — update by hand" (link to the site's Upload Plugin screen) or
	 * "Connector 0.7.0: update available" (link to Plugins, where it updates like any plugin;
	 * FM Connector links to Add plugin, since the new connector has another slug).
	 */
	public static function connector_notice( $site, $ver, $state, $context ) {
		if ( ! $state ) {
			return;
		}
		$label = '0.1' === $ver ? '0.1.x' : $ver;
		// Connectors before 0.4.0 are FM Connector, this connector's former name.
		$old_name = version_compare( '0.1' === $ver ? '0.1.0' : $ver, '0.4.0', '<' );
		if ( 'manual' === $state ) {
			$url   = USMD_Sites::upload_url( $site );
			/* translators: %s: connector version. */
			$text  = sprintf( __( 'Connector %s: update by hand', 'unstoppable-site-manager' ), $label );
			$title = __( 'This connector can\'t receive plugins from the dashboard. Opens the site\'s Upload Plugin screen: upload the connector ZIP from WordPress.org and choose "Replace current with uploaded". After this one update, connector updates can be pushed from here.', 'unstoppable-site-manager' );
			$attrs = ' target="_blank" rel="noopener"';
		} else {
			// FM Connector has another slug, so it is replaced from Add plugin; newer ones update like any plugin.
			$url   = $old_name ? admin_url( 'admin.php?page=usmd-plugins&view=add' ) : admin_url( 'admin.php?page=usmd-plugins' );
			/* translators: %s: connector version. */
			$text  = $old_name
				/* translators: %s: connector version. */
				? sprintf( __( 'FM Connector %s: switch to the new connector', 'unstoppable-site-manager' ), $label )
				/* translators: %s: connector version. */
				: sprintf( __( 'Connector %s: update available', 'unstoppable-site-manager' ), $label );
			$title = $old_name
				? __( 'On Plugins > Add plugin, search WordPress.org for Unstoppable Site Connector and install it on this site. It takes over the connection (no re-pairing).', 'unstoppable-site-manager' )
				: __( 'It is on WordPress.org, so it updates like any other plugin: Update all on the site, or Update on the Plugins screen. It stays connected.', 'unstoppable-site-manager' );
			$attrs = '';
		}
		printf(
			'<p class="usmd-connector-old usmd-connector-old-%1$s is-%2$s"><a href="%3$s" title="%4$s"%5$s>%6$s%7$s</a></p>',
			esc_attr( $context ),
			esc_attr( $state ),
			esc_url( $url ),
			esc_attr( $title ),
			$attrs, // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string.
			esc_html( $text ),
			'manual' === $state ? ' ↗' : ''
		);
	}

	/** Site page: known vulnerabilities in what is installed. */
	/**
	 * Updates waiting on a site, keyed the way vulnerability items are:
	 * "plugin:<slug>", "theme:<slug>" or "core" => array( update item, new version ).
	 */
	public static function update_map( $site ) {
		$st  = USMD_Sites::status( $site );
		$map = array();
		foreach ( isset( $st['plugins'] ) ? (array) $st['plugins'] : array() as $p ) {
			if ( ! empty( $p['update'] ) && ! empty( $p['file'] ) ) {
				$map[ 'plugin:' . USMD_Vulns::slug_from_file( $p['file'] ) ] = array( 'plugin:' . $p['file'], (string) $p['update'] );
			}
		}
		foreach ( isset( $st['themes'] ) ? (array) $st['themes'] : array() as $t ) {
			if ( ! empty( $t['update'] ) && ! empty( $t['slug'] ) ) {
				$map[ 'theme:' . sanitize_key( $t['slug'] ) ] = array( 'theme:' . $t['slug'], (string) $t['update'] );
			}
		}
		if ( ! empty( $st['core']['update'] ) ) {
			$map['core'] = array( 'core', (string) $st['core']['update'] );
		}
		return $map;
	}

	/** A button that updates one plugin, theme or WordPress on this site. */
	public static function update_button( $item, $name, $version, $class = '' ) {
		printf(
			'<button type="button" class="button button-small usmd-update-one %1$s" data-item="%2$s" data-name="%3$s">%4$s</button>',
			esc_attr( $class ),
			esc_attr( $item ),
			esc_attr( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ),
			/* translators: %s: version number. */
			esc_html( sprintf( __( 'Update to %s', 'unstoppable-site-manager' ), $version ) )
		);
	}

	public static function security_panel( $site ) {
		if ( ! USMD_Vulns::enabled() ) {
			return;
		}
		$r      = USMD_Vulns::for_site( $site->id );
		$upd    = self::update_map( $site );
		$labels = array(
			'critical' => __( 'Critical', 'unstoppable-site-manager' ),
			'high'     => __( 'High', 'unstoppable-site-manager' ),
			'medium'   => __( 'Medium', 'unstoppable-site-manager' ),
			'low'      => __( 'Low', 'unstoppable-site-manager' ),
			'unrated'  => __( 'Unrated', 'unstoppable-site-manager' ),
		);
		$types  = array(
			'plugin' => __( 'Plugin', 'unstoppable-site-manager' ),
			'theme'  => __( 'Theme', 'unstoppable-site-manager' ),
			'core'   => __( 'WordPress', 'unstoppable-site-manager' ),
		);
		?>
		<div class="usmd-panel usmd-security<?php echo ( $r && $r['items'] ) ? ' has-vulns' : ''; ?>" id="usmd-security">
			<h2><?php esc_html_e( 'Security: known vulnerabilities', 'unstoppable-site-manager' ); ?></h2>
			<?php if ( ! $r ) : ?>
				<p class="usmd-muted"><?php esc_html_e( 'Not checked yet. Click Refresh now to check.', 'unstoppable-site-manager' ); ?></p>
			<?php elseif ( ! $r['items'] ) : ?>
				<p class="usmd-security-ok"><?php echo esc_html( sprintf( /* translators: %s: time ago. */ __( 'No known vulnerabilities in this site\'s plugins, themes or WordPress version. Checked %s.', 'unstoppable-site-manager' ), self::ago( gmdate( 'Y-m-d H:i:s', $r['checked'] ) ) ) ); ?></p>
			<?php else : ?>
				<ul class="usmd-vuln-list">
					<?php foreach ( $r['items'] as $it ) : ?>
						<li>
							<div class="usmd-vuln-item">
								<strong><?php echo esc_html( $it['name'] ); ?></strong>
								<span class="usmd-muted"><?php echo esc_html( $types[ $it['type'] ] . ' ' . $it['version'] ); ?></span>
								<?php
								$key = 'core' === $it['type'] ? 'core' : $it['type'] . ':' . $it['slug'];
								if ( isset( $upd[ $key ] ) ) {
									self::update_button( $upd[ $key ][0], $it['name'], $upd[ $key ][1], 'button-primary' );
								}
								?>
							</div>
							<ul>
								<?php foreach ( $it['vulns'] as $v ) : ?>
									<li>
										<span class="usmd-sev is-<?php echo esc_attr( $v['severity'] ); ?>"><?php echo esc_html( $labels[ $v['severity'] ] . ( $v['score'] ? ' ' . number_format_i18n( $v['score'], 1 ) : '' ) ); ?></span>
										<?php if ( $v['link'] ) : ?>
											<a href="<?php echo esc_url( $v['link'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $v['title'] ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $v['title'] ); ?>
										<?php endif; ?>
										<span class="usmd-vuln-fix">
											<?php
											if ( $v['unfixed'] ) {
												esc_html_e( 'No fix available yet: consider deactivating or replacing it.', 'unstoppable-site-manager' );
											} elseif ( $v['fixed_in'] ) {
												/* translators: %s: version number. */
												echo esc_html( sprintf( __( 'Fixed in %s. Update to fix.', 'unstoppable-site-manager' ), $v['fixed_in'] ) );
											} elseif ( $v['max'] ) {
												/* translators: %s: version number. */
												echo esc_html( sprintf( __( 'Affects versions up to %s. Update to fix.', 'unstoppable-site-manager' ), $v['max'] ) );
											}
											?>
										</span>
									</li>
								<?php endforeach; ?>
							</ul>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="usmd-muted usmd-vuln-source">
					<?php
					printf(
						/* translators: 1: time ago, 2: link to WPVulnerability. */
						esc_html__( 'Checked %1$s against %2$s.', 'unstoppable-site-manager' ),
						esc_html( self::ago( gmdate( 'Y-m-d H:i:s', $r['checked'] ) ) ),
						'<a href="https://www.wpvulnerability.com/" target="_blank" rel="noopener">WPVulnerability</a>'
					);
					if ( ! empty( $r['partial'] ) ) {
						echo ' ' . esc_html__( 'Some items could not be checked this time.', 'unstoppable-site-manager' );
					}
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Site page: who gets this site's reports. */
	public static function client_panel( $site, $back = '' ) {
		$last = USMD_Report_Mail::last_sent( $site->id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$saved = isset( $_GET['client'] );
		?>
		<div class="usmd-panel usmd-client" id="usmd-client">
			<h2><?php esc_html_e( 'Client', 'unstoppable-site-manager' ); ?><?php if ( $saved ) : ?> <span class="usmd-saved"><?php esc_html_e( 'Saved', 'unstoppable-site-manager' ); ?></span><?php endif; ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="usmd-site-client">
				<input type="hidden" name="action" value="usmd_site_client">
				<input type="hidden" name="site" value="<?php echo (int) $site->id; ?>">
				<?php wp_nonce_field( 'usmd_site_client' ); ?>
				<label for="usmd-site-client-<?php echo (int) $site->id; ?>"><?php esc_html_e( 'Belongs to', 'unstoppable-site-manager' ); ?></label>
				<div class="usmd-site-client-row">
					<?php echo USMD_Clients::select( 'client_id', (int) $site->client_id, __( 'No client', 'unstoppable-site-manager' ), ' id="usmd-site-client-' . (int) $site->id . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in select(). ?>
					<input type="text" name="new_client" class="usmd-new-client" placeholder="<?php esc_attr_e( 'or new client name', 'unstoppable-site-manager' ); ?>" aria-label="<?php esc_attr_e( 'New client name', 'unstoppable-site-manager' ); ?>">
					<?php submit_button( __( 'Set', 'unstoppable-site-manager' ), 'secondary', 'submit', false ); ?>
				</div>
				<?php if ( $site->client_id && USMD_Clients::get( $site->client_id ) ) : ?>
					<p class="usmd-muted"><a href="<?php echo esc_url( USMD_Clients::page_url( array( 'client' => (int) $site->client_id ) ) ); ?>"><?php esc_html_e( 'Edit this client and its branding', 'unstoppable-site-manager' ); ?></a></p>
				<?php endif; ?>
				<?php $brand_line = USMD_Branding::describe( $site ); ?>
				<?php if ( $brand_line ) : ?>
					<p class="usmd-muted usmd-brand-line"><?php echo esc_html( $brand_line ); ?></p>
				<?php endif; ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="usmd-client-form">
				<input type="hidden" name="action" value="usmd_client">
				<input type="hidden" name="site" value="<?php echo (int) $site->id; ?>">
				<?php wp_nonce_field( 'usmd_client' ); ?>
				<label for="usmd-client-name-<?php echo (int) $site->id; ?>"><?php esc_html_e( 'Contact name', 'unstoppable-site-manager' ); ?></label>
				<input id="usmd-client-name-<?php echo (int) $site->id; ?>" name="client_name" class="widefat" value="<?php echo esc_attr( $site->client_name ); ?>" placeholder="<?php esc_attr_e( 'Used in the greeting: Hi Sarah,', 'unstoppable-site-manager' ); ?>">
				<label for="usmd-client-email-<?php echo (int) $site->id; ?>"><?php esc_html_e( 'Report email', 'unstoppable-site-manager' ); ?></label>
				<input id="usmd-client-email-<?php echo (int) $site->id; ?>" name="client_email" class="widefat" value="<?php echo esc_attr( $site->client_email ); ?>" placeholder="owner@clientsite.com, manager@clientsite.com">
				<label class="usmd-client-auto"><input type="checkbox" name="report_auto" value="1" <?php checked( ! empty( $site->report_auto ) ); ?>> <?php esc_html_e( 'Email the monthly report automatically', 'unstoppable-site-manager' ); ?></label>
				<p class="usmd-muted">
					<?php
					$day = (int) self::settings()['report_day'];
					if ( ! $day ) {
						esc_html_e( 'Automatic sending is off in Settings.', 'unstoppable-site-manager' );
					} else {
						/* translators: %d: day of the month. */
						echo esc_html( sprintf( __( 'Sent on day %d of each month.', 'unstoppable-site-manager' ), $day ) );
					}
					if ( $last && ! empty( $last['to'] ) ) {
						/* translators: 1: month, 2: time ago. */
						echo ' ' . esc_html( sprintf( __( 'Last sent: %1$s report, %2$s.', 'unstoppable-site-manager' ), wp_date( 'F Y', strtotime( $last['month'] . '-01' ) ), human_time_diff( $last['time'] ) . ' ' . __( 'ago', 'unstoppable-site-manager' ) ) );
					}
					?>
				</p>
				<?php $usmd_fail = USMD_Report_Mail::failure( $site->id ); ?>
				<?php if ( $usmd_fail ) : ?>
					<p class="usmd-report-failed"><strong><?php esc_html_e( 'Last attempt failed:', 'unstoppable-site-manager' ); ?></strong> <?php echo esc_html( $usmd_fail ); ?></p>
				<?php endif; ?>
				<?php submit_button( __( 'Save client', 'unstoppable-site-manager' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Reports: every site's report contact, schedule and last send in one place. */
	public static function page_reports() {
		$s      = self::settings();
		$months = USMD_Report_Mail::months();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$pick   = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
		$month  = isset( $months[ $pick ] ) ? $pick : array_keys( $months )[1]; // Default: last month.
		$label  = wp_date( 'F Y', strtotime( $month . '-01' ) );
		$is_now = array_keys( $months )[0] === $month;
		$sites  = USMD_Sites::all_starred_first();
		$with   = 0;
		foreach ( $sites as $site ) {
			$with += '' !== trim( (string) $site->client_email ) ? 1 : 0;
		}
		$auto  = 0;
		foreach ( $sites as $site ) {
			$auto += ( $site->report_auto && $site->client_email ) ? 1 : 0;
		}
		?>
		<div class="wrap usmd-wrap usmd-reports">
			<h1><?php esc_html_e( 'Client reports', 'unstoppable-site-manager' ); ?></h1>
			<?php
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
			if ( isset( $_GET['one'] ) ) {
				$usmd_one = USMD_Sites::get( isset( $_GET['site'] ) ? absint( $_GET['site'] ) : 0 );
				if ( 'sent' === $_GET['one'] && $usmd_one ) {
					/* translators: 1: month, 2: site name. */
					echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'The %1$s report for %2$s was emailed.', 'unstoppable-site-manager' ), $label, $usmd_one->name ) ) . '</p></div>';
				} else {
					$usmd_err = get_transient( 'usmd_mail_error_' . get_current_user_id() );
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $usmd_err ? $usmd_err : __( 'The report could not be emailed.', 'unstoppable-site-manager' ) ) . '</p></div>';
				}
			} elseif ( isset( $_GET['sent'] ) ) {
				$usmd_r = array( 'sent' => absint( $_GET['sent'] ), 'failed' => isset( $_GET['failed'] ) ? absint( $_GET['failed'] ) : 0, 'left' => isset( $_GET['left'] ) ? absint( $_GET['left'] ) : 0 );
				echo '<div class="notice ' . ( $usmd_r['failed'] ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html(
					/* translators: 1: sent, 2: failed, 3: still to go. */
					! $usmd_r['left'] ? sprintf( __( 'Reports sent: %1$d. Failed: %2$d.', 'unstoppable-site-manager' ), $usmd_r['sent'], $usmd_r['failed'] )
						. ( ! $usmd_r['sent'] && ! $usmd_r['failed'] ? ' ' . __( 'Every client on the list already has this report.', 'unstoppable-site-manager' ) : '' )
					/* translators: 1: sent, 2: failed, 3: still to go. */
					: sprintf( isset( $_GET['manual'] ) ? __( 'Reports sent: %1$d. Failed: %2$d. Still to go: %3$d (press the button again to send them).', 'unstoppable-site-manager' ) : __( 'Reports sent: %1$d. Failed: %2$d. Still to go (sending in a few minutes): %3$d.', 'unstoppable-site-manager' ), $usmd_r['sent'], $usmd_r['failed'], $usmd_r['left'] )
				) . ( $usmd_r['failed'] ? ' ' . esc_html__( 'The reason is shown next to each site below.', 'unstoppable-site-manager' ) : '' ) . '</p></div>';
			} else {
				USMD_Report_Mail::overdue_notice();
			}
			// phpcs:enable
			?>
			<p class="usmd-reports-lead">
				<?php
				if ( (int) $s['report_day'] ) {
					/* translators: 1: number of sites, 2: day of month. */
					echo esc_html( sprintf( _n( '%1$d client gets their report by email automatically on day %2$d of each month.', '%1$d clients get their report by email automatically on day %2$d of each month.', $auto, 'unstoppable-site-manager' ), $auto, (int) $s['report_day'] ) );
				} else {
					esc_html_e( 'Automatic sending is off.', 'unstoppable-site-manager' );
				}
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=usmd-settings#usmd-report-email-settings' ) ); ?>"><?php esc_html_e( 'Email settings', 'unstoppable-site-manager' ); ?></a>
			</p>
			<div class="usmd-reports-bar">
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="usmd-reports-month">
					<input type="hidden" name="page" value="usmd-reports">
					<label for="usmd-reports-month"><?php esc_html_e( 'Report for', 'unstoppable-site-manager' ); ?></label>
					<select id="usmd-reports-month" name="month" onchange="this.form.submit()">
						<?php foreach ( $months as $m => $ml ) : ?>
							<option value="<?php echo esc_attr( $m ); ?>" <?php selected( $m, $month ); ?>><?php echo esc_html( $ml ); ?></option>
						<?php endforeach; ?>
					</select>
					<noscript><button type="submit" class="button"><?php esc_html_e( 'Show', 'unstoppable-site-manager' ); ?></button></noscript>
				</form>
				<?php if ( $with ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="usmd-reports-bulk"
						data-ask="<?php echo esc_attr( sprintf( /* translators: %s: month. */ __( 'Email the %s report to these clients now? Clients who were already sent it are skipped.', 'unstoppable-site-manager' ), $label ) ); ?>">
						<input type="hidden" name="action" value="usmd_reports_send_month">
						<input type="hidden" name="month" value="<?php echo esc_attr( $month ); ?>">
						<?php wp_nonce_field( 'usmd_reports_send_month' ); ?>
						<label for="usmd-reports-scope" class="screen-reader-text"><?php esc_html_e( 'Which clients', 'unstoppable-site-manager' ); ?></label>
						<select id="usmd-reports-scope" name="scope">
							<option value="auto"><?php esc_html_e( 'Clients with monthly email on', 'unstoppable-site-manager' ); ?></option>
							<option value="all">
								<?php
								/* translators: %d: number of clients. */
								echo esc_html( sprintf( _n( 'Every client with an email (%d)', 'Every client with an email (%d)', $with, 'unstoppable-site-manager' ), $with ) );
								?>
							</option>
						</select>
						<button type="submit" class="button button-primary">
							<?php
							/* translators: %s: month. */
							echo esc_html( sprintf( __( 'Email the %s report', 'unstoppable-site-manager' ), $label ) );
							?>
						</button>
					</form>
				<?php endif; ?>
			</div>
			<?php if ( $is_now ) : ?>
				<p class="usmd-muted"><?php esc_html_e( 'This month isn\'t over: the report shows what has been done so far. Sending it now doesn\'t stop the full report going out automatically when the month ends.', 'unstoppable-site-manager' ); ?></p>
			<?php endif; ?>
			<table class="widefat striped usmd-table usmd-reports-table">
				<thead><tr>
					<th><?php esc_html_e( 'Site', 'unstoppable-site-manager' ); ?></th>
					<th><?php esc_html_e( 'Client', 'unstoppable-site-manager' ); ?></th>
					<th><?php esc_html_e( 'Monthly email', 'unstoppable-site-manager' ); ?></th>
					<th><?php esc_html_e( 'Last sent', 'unstoppable-site-manager' ); ?></th>
					<th><?php echo esc_html( sprintf( /* translators: %s: month. */ __( '%s report', 'unstoppable-site-manager' ), $label ) ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $sites as $site ) : ?>
					<?php
					$last = USMD_Report_Mail::last_sent( $site->id );
					$done = USMD_Report_Mail::sent( $site->id, $month );
					?>
					<tr>
						<td><a href="<?php echo esc_url( self::site_url( $site->id ) ); ?>"><strong><?php echo esc_html( $site->name ); ?></strong></a><br><span class="usmd-muted"><?php echo esc_html( (string) wp_parse_url( $site->url, PHP_URL_HOST ) ); ?></span></td>
						<td>
							<?php $cn = USMD_Clients::names(); ?>
							<?php if ( $site->client_id && isset( $cn[ (int) $site->client_id ] ) ) : ?>
								<a class="usmd-report-client" href="<?php echo esc_url( USMD_Clients::page_url( array( 'client' => (int) $site->client_id ) ) ); ?>"><strong><?php echo esc_html( $cn[ (int) $site->client_id ] ); ?></strong></a><br>
							<?php endif; ?>
							<?php if ( $site->client_email ) : ?>
								<?php echo esc_html( $site->client_name ? $site->client_name : '' ); ?><?php echo $site->client_name ? '<br>' : ''; ?><span class="usmd-muted"><?php echo esc_html( $site->client_email ); ?></span>
								<br><a class="usmd-report-edit" href="<?php echo esc_url( self::site_url( $site->id ) . '#usmd-client' ); ?>"><?php esc_html_e( 'Edit', 'unstoppable-site-manager' ); ?></a>
							<?php else : ?>
								<a href="<?php echo esc_url( self::site_url( $site->id ) . '#usmd-client' ); ?>"><?php esc_html_e( 'Add email', 'unstoppable-site-manager' ); ?></a>
							<?php endif; ?>
						</td>
						<td><?php echo ( $site->report_auto && $site->client_email ) ? '<span class="usmd-pill usmd-pill-ok">' . esc_html__( 'On', 'unstoppable-site-manager' ) . '</span>' : '<span class="usmd-muted">' . esc_html__( 'Off', 'unstoppable-site-manager' ) . '</span>'; ?></td>
						<td><?php echo $last && ! empty( $last['to'] ) ? esc_html( sprintf( /* translators: 1: month, 2: date. */ __( '%1$s report, %2$s', 'unstoppable-site-manager' ), wp_date( 'M Y', strtotime( $last['month'] . '-01' ) ), wp_date( 'M j', $last['time'] ) ) ) : '<span class="usmd-muted">' . esc_html__( 'Never', 'unstoppable-site-manager' ) . '</span>'; ?></td>
						<td class="usmd-reports-actions">
							<a class="button button-small" href="<?php echo esc_url( self::site_url( $site->id, array( 'view' => 'report', 'month' => $month ) ) ); ?>"><?php esc_html_e( 'View', 'unstoppable-site-manager' ); ?></a>
							<?php if ( $site->client_email ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="usmd_report_send">
									<input type="hidden" name="site" value="<?php echo (int) $site->id; ?>">
									<input type="hidden" name="month" value="<?php echo esc_attr( $month ); ?>">
									<input type="hidden" name="to" value="<?php echo esc_attr( $site->client_email ); ?>">
									<input type="hidden" name="back" value="reports">
									<?php wp_nonce_field( 'usmd_report_send' ); ?>
									<button type="submit" class="button button-small"><?php echo $done && ! empty( $done['to'] ) ? esc_html__( 'Send again', 'unstoppable-site-manager' ) : esc_html__( 'Send now', 'unstoppable-site-manager' ); ?></button>
								</form>
								<?php if ( $done && ! empty( $done['to'] ) ) : ?><span class="usmd-muted usmd-reports-sent" title="<?php esc_attr_e( 'Accepted by your mail server on this date. Accepted does not prove it reached the inbox.', 'unstoppable-site-manager' ); ?>">✓ <?php echo esc_html( wp_date( 'M j', $done['time'] ) ); ?></span><?php endif; ?>
								<?php if ( $done && ! empty( $done['skipped'] ) ) : ?><span class="usmd-muted usmd-reports-sent"><?php esc_html_e( 'Skipped', 'unstoppable-site-manager' ); ?></span><?php endif; ?>
								<?php if ( $done && empty( $done['to'] ) ) : ?><span class="usmd-report-failed" title="<?php echo esc_attr( isset( $done['error'] ) ? $done['error'] : '' ); ?>">✕ <?php echo esc_html( isset( $done['error'] ) && $done['error'] ? $done['error'] : __( 'Failed', 'unstoppable-site-manager' ) ); ?></span><?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public static function page_grid() {
		$sites   = USMD_Sites::all();
		// Totals for the tiles at the top (the browser keeps them current after refreshes).
		$t = array( 'plugins' => 0, 'plugin_sites' => 0, 'themes' => 0, 'theme_sites' => 0, 'core_sites' => 0, 'errors' => 0, 'connector' => 0, 'connector_manual' => 0, 'vulns' => 0, 'vuln_sites' => 0 );
		foreach ( $sites as $s ) {
			$t['plugins']      += (int) $s->plugin_updates;
			$t['plugin_sites'] += $s->plugin_updates ? 1 : 0;
			$t['themes']       += (int) $s->theme_updates;
			$t['theme_sites']  += $s->theme_updates ? 1 : 0;
			$t['core_sites']   += $s->core_update ? 1 : 0;
			$t['errors']       += ( $s->last_error || USMD_Monitor::is_down( $s->id ) ) ? 1 : 0;
			$cs                 = USMD_Sites::connector_state( $s );
			$t['connector']        += $cs ? 1 : 0;
			$t['connector_manual'] += 'manual' === $cs ? 1 : 0;
			$vc                     = USMD_Vulns::enabled() ? USMD_Vulns::count( $s->id ) : 0;
			$t['vulns']            += $vc;
			$t['vuln_sites']       += $vc ? 1 : 0;
		}
		$on = static function ( $n ) {
			/* translators: %d: number of sites */
			return $n ? sprintf( _n( 'on %d site', 'on %d sites', $n, 'unstoppable-site-manager' ), $n ) : __( 'all up to date', 'unstoppable-site-manager' );
		};
		?>
		<div class="wrap usmd-wrap">
			<h1 class="wp-heading-inline">Sites</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=usmd-add' ) ); ?>" class="page-title-action">Add site</a>
			<?php USMD_Report_Mail::overdue_notice(); ?>

			<?php if ( ! $sites ) : ?>
				<div class="usmd-empty">
					<h2>No sites yet</h2>
					<p>Install <strong>Unstoppable Site Connector</strong> on a client site, generate a connection key under Tools &gt; Unstoppable Site Connector, and paste it here.</p>
					<?php self::connector_box(); ?>
					<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=usmd-add' ) ); ?>">Add your first site</a>
				</div>
			</div>
				<?php
				return;
			endif;
			?>

			<div class="usmd-stats" id="usmd-stats">
				<button type="button" class="usmd-stat" data-filter="all">
					<strong data-stat="sites"><?php echo count( $sites ); ?></strong>
					<span><?php esc_html_e( 'Sites', 'unstoppable-site-manager' ); ?></span>
				</button>
				<button type="button" class="usmd-stat usmd-stat-plugins<?php echo $t['plugins'] ? ' has-updates' : ''; ?>" data-filter="plugins" title="<?php esc_attr_e( 'Show sites with plugin updates', 'unstoppable-site-manager' ); ?>">
					<strong data-stat="plugins"><?php echo (int) $t['plugins']; ?></strong>
					<span><?php esc_html_e( 'Plugin updates', 'unstoppable-site-manager' ); ?></span>
					<small data-stat="plugin-sites"><?php echo esc_html( $on( $t['plugin_sites'] ) ); ?></small>
				</button>
				<button type="button" class="usmd-stat usmd-stat-themes<?php echo $t['themes'] ? ' has-updates' : ''; ?>" data-filter="themes" title="<?php esc_attr_e( 'Show sites with theme updates', 'unstoppable-site-manager' ); ?>">
					<strong data-stat="themes"><?php echo (int) $t['themes']; ?></strong>
					<span><?php esc_html_e( 'Theme updates', 'unstoppable-site-manager' ); ?></span>
					<small data-stat="theme-sites"><?php echo esc_html( $on( $t['theme_sites'] ) ); ?></small>
				</button>
				<button type="button" class="usmd-stat usmd-stat-core<?php echo $t['core_sites'] ? ' has-updates' : ''; ?>" data-filter="core" title="<?php esc_attr_e( 'Show sites with a WordPress core update', 'unstoppable-site-manager' ); ?>">
					<strong data-stat="core"><?php echo (int) $t['core_sites']; ?></strong>
					<span><?php esc_html_e( 'WordPress core updates', 'unstoppable-site-manager' ); ?></span>
					<small data-stat="core-sites"><?php echo esc_html( $on( $t['core_sites'] ) ); ?></small>
				</button>
				<?php if ( USMD_Vulns::enabled() ) : ?>
					<button type="button" class="usmd-stat usmd-stat-vulns<?php echo $t['vulns'] ? ' is-bad' : ''; ?>" data-filter="vulns" title="<?php esc_attr_e( 'Show sites with known vulnerabilities', 'unstoppable-site-manager' ); ?>">
						<strong data-stat="vulns"><?php echo (int) $t['vulns']; ?></strong>
						<span><?php esc_html_e( 'Vulnerable items', 'unstoppable-site-manager' ); ?></span>
						<small data-stat="vuln-sites"><?php echo esc_html( $on( $t['vuln_sites'] ) ); ?></small>
					</button>
				<?php endif; ?>
				<button type="button" class="usmd-stat usmd-stat-errors<?php echo $t['errors'] ? ' is-bad' : ''; ?>" data-filter="problem" title="<?php esc_attr_e( 'Show sites that are down or not reporting', 'unstoppable-site-manager' ); ?>">
					<strong data-stat="errors"><?php echo (int) $t['errors']; ?></strong>
					<span><?php esc_html_e( 'Connection problems', 'unstoppable-site-manager' ); ?></span>
				</button>
				<button type="button" class="usmd-stat usmd-stat-connector<?php echo $t['connector'] ? ' has-updates' : ''; ?>" data-filter="connector" <?php echo $t['connector'] ? '' : 'hidden'; ?> title="<?php esc_attr_e( 'Show sites running an older connector', 'unstoppable-site-manager' ); ?>">
					<strong data-stat="connector"><?php echo (int) $t['connector']; ?></strong>
					<span><?php esc_html_e( 'Old connectors', 'unstoppable-site-manager' ); ?></span>
					<small data-stat="connector-manual">
						<?php
						/* translators: %d: number of sites. */
						echo esc_html( $t['connector_manual'] ? sprintf( _n( '%d needs a manual update', '%d need a manual update', $t['connector_manual'], 'unstoppable-site-manager' ), $t['connector_manual'] ) : __( 'update like any plugin', 'unstoppable-site-manager' ) );
						?>
					</small>
				</button>
			</div>

			<div class="usmd-toolbar">
				<input type="search" id="usmd-search" placeholder="Search sites…" class="regular-text">
				<?php if ( USMD_Clients::names() ) : ?>
					<?php
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
					$pick = isset( $_GET['client'] ) ? absint( $_GET['client'] ) : 0;
					?>
					<label for="usmd-client-filter" class="screen-reader-text"><?php esc_html_e( 'Client', 'unstoppable-site-manager' ); ?></label>
					<?php echo USMD_Clients::select( 'client', $pick, __( 'All clients', 'unstoppable-site-manager' ), ' id="usmd-client-filter"' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in select(). ?>
				<?php endif; ?>
				<label class="usmd-groupby">
					<span><?php esc_html_e( 'Group by', 'unstoppable-site-manager' ); ?></span>
					<select id="usmd-group-by">
						<option value="group"<?php selected( 'group', USMD_Groups::group_by() ); ?>><?php esc_html_e( 'Group', 'unstoppable-site-manager' ); ?></option>
						<option value="client"<?php selected( 'client', USMD_Groups::group_by() ); ?>><?php esc_html_e( 'Client', 'unstoppable-site-manager' ); ?></option>
						<option value="none"<?php selected( 'none', USMD_Groups::group_by() ); ?>><?php esc_html_e( 'None', 'unstoppable-site-manager' ); ?></option>
					</select>
				</label>
				<button type="button" class="button" id="usmd-pick-start" title="<?php esc_attr_e( 'Tick sites to move them into a group', 'unstoppable-site-manager' ); ?>"><?php esc_html_e( 'Select sites', 'unstoppable-site-manager' ); ?></button>
				<a class="button-link usmd-manage-groups" href="<?php echo esc_url( USMD_Groups::page_url() ); ?>"><?php esc_html_e( 'Groups', 'unstoppable-site-manager' ); ?></a>
				<div class="usmd-filters" role="group" aria-label="Filter sites">
					<button type="button" class="button is-active" data-filter="all">All</button>
					<button type="button" class="button" data-filter="updates">Needs updates</button>
					<button type="button" class="button" data-filter="problem">Problems</button>
					<button type="button" class="button" data-filter="ssl">SSL</button>
				</div>
				<div class="usmd-sizes" role="group" aria-label="Card size">
					<button type="button" class="button" data-size="s" title="Small cards">S</button>
					<button type="button" class="button" data-size="m" title="Medium cards">M</button>
					<button type="button" class="button" data-size="l" title="Large cards">L</button>
					<button type="button" class="button" data-size="list" title="<?php esc_attr_e( 'List: one row per site, no screenshots', 'unstoppable-site-manager' ); ?>"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'List', 'unstoppable-site-manager' ); ?></span></button>
				</div>
				<div class="usmd-bulk">
					<?php if ( 'off' !== USMD_Thumbs::provider() ) : ?>
						<button type="button" class="button" id="usmd-retake-missing" disabled><?php esc_html_e( 'Retake missing screenshots', 'unstoppable-site-manager' ); ?></button>
					<?php endif; ?>
					<button type="button" class="button" id="usmd-sync-all">Refresh all</button>
					<button type="button" class="button button-primary" id="usmd-update-all">Update all sites</button>
				</div>
			</div>
			<div id="usmd-progress" class="usmd-progress" hidden></div>

			<?php
			$starred  = array_values( array_filter( $sites, static function ( $s ) { return ! empty( $s->starred ); } ) );
			$by       = USMD_Groups::group_by();
			$sections = USMD_Groups::sections();
			$buckets  = array();
			foreach ( $sites as $s ) {
				if ( empty( $s->starred ) ) {
					$buckets[ USMD_Groups::section_of( $s ) ][] = $s;
				}
			}
			?>
			<div class="usmd-pickbar" id="usmd-pickbar" hidden>
				<strong id="usmd-pick-count">0</strong> <?php esc_html_e( 'selected', 'unstoppable-site-manager' ); ?>
				<button type="button" class="button-link" id="usmd-pick-all"><?php esc_html_e( 'Select all shown', 'unstoppable-site-manager' ); ?></button>
				<span class="usmd-pickbar-move">
					<label for="usmd-pick-group"><?php esc_html_e( 'Move to group', 'unstoppable-site-manager' ); ?></label>
					<?php echo USMD_Groups::select( 'group', 0, __( 'No group', 'unstoppable-site-manager' ), ' id="usmd-pick-group"' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in select(). ?>
					<input type="text" id="usmd-pick-new" maxlength="80" placeholder="<?php esc_attr_e( 'or new group name', 'unstoppable-site-manager' ); ?>">
					<button type="button" class="button button-primary" id="usmd-pick-move" disabled><?php esc_html_e( 'Move', 'unstoppable-site-manager' ); ?></button>
				</span>
				<button type="button" class="button" id="usmd-pick-done"><?php esc_html_e( 'Done', 'unstoppable-site-manager' ); ?></button>
			</div>

			<section class="usmd-grid-section" id="usmd-starred-section" data-section="starred"<?php echo $starred ? '' : ' hidden'; ?>>
				<?php self::section_head( 'starred', '<span class="usmd-star-icon" aria-hidden="true">★</span> ' . esc_html__( 'Starred', 'unstoppable-site-manager' ) ); ?>
				<div class="usmd-grid usmd-size-s" id="usmd-grid-starred">
					<?php
					foreach ( $starred as $s ) {
						echo self::card_html( $s ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
					}
					?>
				</div>
			</section>
			<?php foreach ( $sections as $sec ) : ?>
				<?php $in = isset( $buckets[ $sec['key'] ] ) ? $buckets[ $sec['key'] ] : array(); ?>
				<section class="usmd-grid-section usmd-group-section" data-section="<?php echo esc_attr( $sec['key'] ); ?>"<?php echo 'all' === $sec['key'] ? ' id="usmd-all-section"' : ''; ?><?php echo ( $in || 'all' === $sec['key'] ) ? '' : ' hidden'; ?>>
					<?php
					$title = USMD_Groups::dot( $sec['color'] ) . esc_html( $sec['title'] );
					if ( 'all' === $sec['key'] && ! $starred ) {
						self::section_head( 'all', $title, true );
					} else {
						self::section_head( $sec['key'], $title );
					}
					?>
					<div class="usmd-grid usmd-size-s"<?php echo 'all' === $sec['key'] ? ' id="usmd-grid"' : ''; ?> data-grid="<?php echo esc_attr( $sec['key'] ); ?>">
						<?php
						foreach ( $in as $s ) {
							echo self::card_html( $s ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
						}
						?>
					</div>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * A Sites-screen section heading: fold button, title, count, and Refresh /
	 * Update for just the sites shown in it.
	 */
	private static function section_head( $key, $title_html, $hidden = false ) {
		?>
		<div class="usmd-section-head"<?php echo $hidden ? ' hidden' : ''; ?>>
			<h2 class="usmd-grid-title">
				<button type="button" class="usmd-fold" aria-expanded="true" data-fold="<?php echo esc_attr( $key ); ?>">
					<span class="usmd-fold-icon" aria-hidden="true">▾</span>
					<?php echo $title_html; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts by the caller. ?>
					<span class="usmd-muted" data-count></span>
				</button>
			</h2>
			<span class="usmd-section-actions">
				<button type="button" class="button button-small usmd-section-act" data-section-act="refresh"><?php esc_html_e( 'Refresh', 'unstoppable-site-manager' ); ?></button>
				<button type="button" class="button button-small usmd-section-act" data-section-act="update"><?php esc_html_e( 'Update', 'unstoppable-site-manager' ); ?> <span data-section-updates></span></button>
			</span>
		</div>
		<?php
	}

	/* ---------- add site ---------- */

	/**
	 * Where to get the connector: its WordPress.org page, and a shortcut that opens
	 * Plugins > Add New on the client's site already searched for it.
	 */
	public static function connector_box() {
		$slug = apply_filters( 'usmd_connector_slug', USMD_CONNECTOR_SLUG );
		$page = apply_filters( 'usmd_connector_page', USMD_CONNECTOR_PAGE );
		?>
		<div class="usmd-connector-box" id="usmd-connector">
			<div class="usmd-connector-box-text">
				<h2><?php esc_html_e( 'Step 1: put the connector on the client site', 'unstoppable-site-manager' ); ?></h2>
				<p><?php esc_html_e( 'Install Unstoppable Site Connector on the client site, from WordPress.org (search for it under Plugins > Add New) or by uploading the ZIP, and activate it.', 'unstoppable-site-manager' ); ?></p>
			</div>
			<div class="usmd-connector-actions">
				<a class="button button-primary" href="<?php echo esc_url( USMD_Connector_Zip::download_url() ); ?>">
					<?php esc_html_e( 'Download the connector ZIP', 'unstoppable-site-manager' ); ?>
				</a>
				<a class="button" href="<?php echo esc_url( $page ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'View on WordPress.org ↗', 'unstoppable-site-manager' ); ?>
				</a>
				<form class="usmd-connector-open" id="usmd-connector-open" data-slug="<?php echo esc_attr( $slug ); ?>">
					<label for="usmd-client-url" class="screen-reader-text"><?php esc_html_e( 'Client site address', 'unstoppable-site-manager' ); ?></label>
					<input type="text" inputmode="url" autocomplete="url" id="usmd-client-url" class="regular-text" placeholder="clientsite.com" required>
					<button type="submit" class="button"><?php esc_html_e( 'Install it on their site ↗', 'unstoppable-site-manager' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	public static function page_add() {
		$err = get_transient( 'usmd_add_error_' . get_current_user_id() );
		delete_transient( 'usmd_add_error_' . get_current_user_id() );
		?>
		<div class="wrap usmd-wrap">
			<h1>Add a site</h1>
			<?php if ( $err ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $err ); ?></p></div>
			<?php endif; ?>
			<?php self::connector_box(); ?>
			<h2 class="usmd-add-one"><?php esc_html_e( 'Connect one site', 'unstoppable-site-manager' ); ?></h2>
			<ol class="usmd-steps">
				<li>On the client site, install and activate <strong>Unstoppable Site Connector</strong> (see above).</li>
				<li>Go to <strong>Tools &gt; Unstoppable Site Connector</strong> and click <strong>Generate connection key</strong>.</li>
				<li>Paste the key below. It works once and expires after 15 minutes.</li>
			</ol>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="usmd_add">
				<?php wp_nonce_field( 'usmd_add' ); ?>
				<textarea name="key" rows="4" class="large-text code" required placeholder="Paste connection key"></textarea>
				<?php submit_button( 'Connect site' ); ?>
			</form>
			<?php USMD_Bulk::box(); ?>
			<?php USMD_Move::section(); ?>
		</div>
		<?php
	}

	public static function handle_add() {
		if ( ! current_user_can( USMD_Security::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'usmd_add' );
		$key = isset( $_POST['key'] ) ? sanitize_textarea_field( wp_unslash( $_POST['key'] ) ) : '';
		$id  = USMD_Client::pair( $key );
		if ( is_wp_error( $id ) ) {
			set_transient( 'usmd_add_error_' . get_current_user_id(), $id->get_error_message(), 120 );
			wp_safe_redirect( admin_url( 'admin.php?page=usmd-add' ) );
			exit;
		}
		wp_safe_redirect( self::site_url( $id, array( 'added' => 1 ) ) );
		exit;
	}

	/** Reconnect: pair an existing site again with a new connection key, keeping everything about it. */
	public static function handle_reconnect() {
		if ( ! current_user_can( USMD_Security::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'usmd_reconnect' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$site = USMD_Sites::get( isset( $_POST['site'] ) ? absint( $_POST['site'] ) : 0 );
		$key  = isset( $_POST['key'] ) ? sanitize_textarea_field( wp_unslash( $_POST['key'] ) ) : '';
		// phpcs:enable
		if ( ! $site ) {
			wp_die( esc_html__( 'Site not found.', 'unstoppable-site-manager' ) );
		}
		$old = $site->url;
		$id  = USMD_Client::pair( $key, $site->id );
		if ( is_wp_error( $id ) ) {
			set_transient( 'usmd_reconnect_error_' . get_current_user_id(), $id->get_error_message(), 120 );
			wp_safe_redirect( self::site_url( $site->id, array( 'reconnect' => 'error' ) ) . '#usmd-reconnect' );
			exit;
		}
		$now = USMD_Sites::get( $id );
		USMD_Sites::add_local_activity( $id, 'connector', 'reconnected', $now ? $now->url : '' );
		wp_safe_redirect( self::site_url( $id, array( 'reconnect' => ( $now && untrailingslashit( $now->url ) !== untrailingslashit( $old ) ) ? 'moved' : 'ok' ) ) );
		exit;
	}

	/** The Reconnect box on a site page: open by itself when the site can't be reached. */
	private static function reconnect_box( $site ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$state = isset( $_GET['reconnect'] ) ? sanitize_key( $_GET['reconnect'] ) : '';
		// phpcs:enable
		$err   = 'error' === $state ? get_transient( 'usmd_reconnect_error_' . get_current_user_id() ) : '';
		$open  = 'error' === $state || ( $site->last_error && ! preg_match( '/\bHTTP (401|403|406|429)\b/', (string) $site->last_error ) && 0 !== strpos( (string) $site->last_error, 'Could not reach the site' ) );
		?>
		<details class="usmd-reconnect" id="usmd-reconnect"<?php echo $open ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Reconnect this site with a new connection key', 'unstoppable-site-manager' ); ?></summary>
			<?php if ( $err ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $err ); ?></p></div>
			<?php endif; ?>
			<p class="usmd-muted"><?php esc_html_e( 'After moving a site to a new host or address, or reinstalling the connector, make a new key on the site (Tools > Unstoppable Site Connector > Generate connection key) and paste it here. The site keeps its history, client, group, notes and report settings. If the address changed, it is updated here too.', 'unstoppable-site-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="usmd_reconnect">
				<input type="hidden" name="site" value="<?php echo (int) $site->id; ?>">
				<?php wp_nonce_field( 'usmd_reconnect' ); ?>
				<label for="usmd-reconnect-key" class="screen-reader-text"><?php esc_html_e( 'Connection key', 'unstoppable-site-manager' ); ?></label>
				<textarea id="usmd-reconnect-key" name="key" rows="3" class="large-text code" required placeholder="<?php esc_attr_e( 'Paste the connection key', 'unstoppable-site-manager' ); ?>"></textarea>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Reconnect', 'unstoppable-site-manager' ); ?></button></p>
			</form>
		</details>
		<?php
	}

	/* ---------- site detail ---------- */

	/** The connector itself (or the old FM Connector): no deactivate/delete links for it. */
	private static function is_connector_file( $file ) {
		$slug = false !== strpos( $file, '/' ) ? dirname( $file ) : preg_replace( '/\.php$/', '', $file );
		return in_array( $slug, array( 'fm-connector', apply_filters( 'usmd_connector_slug', USMD_CONNECTOR_SLUG ) ), true );
	}

	public static function page_site( $site ) {
		$st      = USMD_Sites::status( $site );
		$plugins = isset( $st['plugins'] ) ? $st['plugins'] : array();
		$themes  = isset( $st['themes'] ) ? $st['themes'] : array();
		$env     = isset( $st['environment'] ) ? $st['environment'] : array();
		$int     = isset( $st['integrations'] ) ? $st['integrations'] : array();
		$core    = isset( $st['core'] ) ? $st['core'] : array();
		$ssl     = isset( $st['ssl'] ) ? $st['ssl'] : array();

		// Updates first, then alphabetical.
		usort(
			$plugins,
			static function ( $a, $b ) {
				return array( empty( $a['update'] ), strtolower( $a['name'] ) ) <=> array( empty( $b['update'] ), strtolower( $b['name'] ) );
			}
		);
		?>
		<div class="wrap usmd-wrap usmd-site" data-site="<?php echo (int) $site->id; ?>">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=unstoppable-site-manager' ) ); ?>">← All sites</a></p>
			<?php if ( isset( $_GET['added'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p>Connected<?php echo $site->push_enabled ? '' : ' in check-in mode (this site can\'t push reports to the dashboard, so the dashboard will poll it every 6 hours)'; ?>.</p></div>
			<?php endif; ?>

			<div class="usmd-site-head">
				<div>
					<h1><?php echo esc_html( $site->name ); ?></h1>
					<a href="<?php echo esc_url( $site->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $site->url ); ?></a>
					<span class="usmd-muted"> · last report <?php echo esc_html( self::ago( $site->last_seen ) ); ?> · <?php echo $site->push_enabled ? 'reports automatically' : 'polled every 6 hours'; ?></span>
					<?php self::connector_notice( $site, USMD_Sites::connector_version( $site ), USMD_Sites::connector_state( $site ), 'page' ); ?>
				</div>
				<div class="usmd-site-actions">
					<button type="button" class="button usmd-act" data-act="refresh" data-site="<?php echo (int) $site->id; ?>" data-reload="1">Refresh now</button>
					<?php if ( $site->updates ) : ?>
						<button type="button" class="button button-primary usmd-act" data-act="update" data-site="<?php echo (int) $site->id; ?>" data-reload="1" title="<?php esc_attr_e( 'Install every waiting plugin, theme and WordPress update on this site', 'unstoppable-site-manager' ); ?>">
							<?php /* translators: %d: number of updates. */ echo esc_html( sprintf( __( 'Update all (%d)', 'unstoppable-site-manager' ), (int) $site->updates ) ); ?>
						</button>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=usmd-plugins&view=add&site=' . (int) $site->id ) ); ?>" title="<?php esc_attr_e( 'Install plugins on this site from WordPress.org, a ZIP file or a web address', 'unstoppable-site-manager' ); ?>"><?php esc_html_e( 'Install plugins', 'unstoppable-site-manager' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::site_url( $site->id, array( 'view' => 'report' ) ) ); ?>">Client report</a>
					<a class="button usmd-login" data-site="<?php echo (int) $site->id; ?>" href="<?php echo esc_url( trailingslashit( $site->url ) . 'wp-admin/' ); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Open WP Admin in a new tab, already signed in', 'unstoppable-site-manager' ); ?>"><?php esc_html_e( 'WP Admin', 'unstoppable-site-manager' ); ?> ↗</a>
					<button type="button" class="button button-link-delete usmd-act" data-act="remove" data-site="<?php echo (int) $site->id; ?>">Remove</button>
				</div>
			</div>

			<p id="usmd-site-status" class="usmd-site-status" role="status" aria-live="polite"></p>
			<?php
			$usmd_st = USMD_Sites::status( $site );
			if ( isset( $usmd_st['connector']['admin_context'] ) && false === $usmd_st['connector']['admin_context'] ) :
				?>
				<div class="notice notice-warning inline usmd-loopback-note"><p>
					<?php esc_html_e( 'This site\'s server blocks requests the site makes to itself, so update checks run outside its admin area. Updates for some paid plugins (such as Crocoblock\'s Jet plugins) may be missing here and may not install from the dashboard. Ask the host to allow loopback requests; WordPress\'s Tools > Site Health shows whether they work.', 'unstoppable-site-manager' ); ?>
				</p></div>
			<?php endif; ?>

			<?php if ( $site->last_error ) : ?>
				<div class="notice notice-error inline"><p><strong>Last error:</strong> <?php echo esc_html( $site->last_error ); ?></p></div>
			<?php endif; ?>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$usmd_rc = isset( $_GET['reconnect'] ) ? sanitize_key( $_GET['reconnect'] ) : '';
			if ( 'ok' === $usmd_rc ) :
				?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Reconnected. Everything about this site was kept.', 'unstoppable-site-manager' ); ?></p></div>
			<?php elseif ( 'moved' === $usmd_rc ) : ?>
				<div class="notice notice-success inline"><p><?php echo esc_html( sprintf( /* translators: %s: new address. */ __( 'Reconnected at its new address, %s. Everything about this site was kept.', 'unstoppable-site-manager' ), $site->url ) ); ?></p></div>
			<?php endif; ?>
			<?php self::reconnect_box( $site ); ?>
			<div id="usmd-progress" class="usmd-progress" hidden></div>

			<div class="usmd-cols">
				<div class="usmd-main">
					<?php USMD_Update_Log::panel( $site ); ?>
					<?php self::security_panel( $site ); ?>
					<div class="usmd-panel">
						<div class="usmd-panel-head">
							<h2>Updates</h2>
							<div>
								<button type="button" class="button" id="usmd-update-selected" disabled>Update selected</button>
								<button type="button" class="button button-primary usmd-act" data-act="update" data-site="<?php echo (int) $site->id; ?>" data-reload="1" <?php disabled( ! $site->updates ); ?>>Update all (<?php echo (int) $site->updates; ?>)</button>
							</div>
						</div>

						<table class="widefat striped usmd-table">
							<thead><tr><td class="check-column"></td><th>WordPress core</th><th>Installed</th><th>Available</th></tr></thead>
							<tbody>
								<tr>
									<th class="check-column"><?php if ( ! empty( $core['update'] ) ) : ?><input type="checkbox" class="usmd-item" value="core"><?php endif; ?></th>
									<td>WordPress</td>
									<td><?php echo esc_html( isset( $core['version'] ) ? $core['version'] : '?' ); ?></td>
									<td>
										<?php
										if ( ! empty( $core['update'] ) ) {
											echo '<span class="usmd-pill usmd-pill-warn">' . esc_html( $core['update'] ) . '</span> ';
											self::update_button( 'core', 'WordPress', $core['update'] );
										} else {
											echo '—';
										}
										?>
									</td>
								</tr>
							</tbody>
						</table>

						<div class="usmd-subhead">
							<h3>Plugins <span class="usmd-muted">(<?php echo count( $plugins ); ?>)</span></h3>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=usmd-plugins&view=add&site=' . (int) $site->id ) ); ?>">+ <?php esc_html_e( 'Add plugin', 'unstoppable-site-manager' ); ?></a>
						</div>
						<table class="widefat striped usmd-table">
							<thead><tr><td class="check-column"></td><th>Plugin</th><th>Installed</th><th>Available</th><th>Status</th></tr></thead>
							<tbody>
							<?php foreach ( $plugins as $p ) : ?>
								<tr>
									<th class="check-column"><?php if ( ! empty( $p['update'] ) ) : ?><input type="checkbox" class="usmd-item" value="<?php echo esc_attr( 'plugin:' . $p['file'] ); ?>"><?php endif; ?></th>
									<td>
										<strong><?php echo esc_html( $p['name'] ); ?></strong><br><code class="usmd-muted"><?php echo esc_html( $p['file'] ); ?></code>
										<?php if ( ! self::is_connector_file( $p['file'] ) ) : ?>
											<div class="usmd-row-actions" data-file="<?php echo esc_attr( $p['file'] ); ?>" data-name="<?php echo esc_attr( html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' ) ); ?>">
												<?php if ( ! empty( $p['active'] ) ) : ?>
													<button type="button" class="button-link usmd-plugin-op" data-op="deactivate"><?php esc_html_e( 'Deactivate', 'unstoppable-site-manager' ); ?></button>
												<?php else : ?>
													<button type="button" class="button-link usmd-plugin-op" data-op="activate"><?php esc_html_e( 'Activate', 'unstoppable-site-manager' ); ?></button>
												<?php endif; ?>
												<span class="usmd-muted" aria-hidden="true">|</span>
												<button type="button" class="button-link usmd-plugin-op usmd-link-danger" data-op="delete"><?php esc_html_e( 'Delete', 'unstoppable-site-manager' ); ?></button>
											</div>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $p['version'] ); ?></td>
									<td>
										<?php
										if ( ! empty( $p['update'] ) ) {
											echo '<span class="usmd-pill usmd-pill-warn">' . esc_html( $p['update'] ) . '</span> ';
											self::update_button( 'plugin:' . $p['file'], $p['name'], $p['update'] );
										} else {
											echo '—';
										}
										?>
									</td>
									<td><?php echo ! empty( $p['active'] ) ? 'Active' : '<span class="usmd-muted">Inactive</span>'; ?><?php echo ! empty( $p['auto_update'] ) ? ' · auto' : ''; ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>

						<h3>Themes <span class="usmd-muted">(<?php echo count( $themes ); ?>)</span></h3>
						<table class="widefat striped usmd-table">
							<thead><tr><td class="check-column"></td><th>Theme</th><th>Installed</th><th>Available</th><th>Status</th></tr></thead>
							<tbody>
							<?php foreach ( $themes as $t ) : ?>
								<tr>
									<th class="check-column"><?php if ( ! empty( $t['update'] ) ) : ?><input type="checkbox" class="usmd-item" value="<?php echo esc_attr( 'theme:' . $t['slug'] ); ?>"><?php endif; ?></th>
									<td><strong><?php echo esc_html( $t['name'] ); ?></strong></td>
									<td><?php echo esc_html( $t['version'] ); ?></td>
									<td>
										<?php
										if ( ! empty( $t['update'] ) ) {
											echo '<span class="usmd-pill usmd-pill-warn">' . esc_html( $t['update'] ) . '</span> ';
											self::update_button( 'theme:' . $t['slug'], $t['name'], $t['update'] );
										} else {
											echo '—';
										}
										?>
									</td>
									<td><?php echo ! empty( $t['active'] ) ? 'Active' : ( ! empty( $t['parent'] ) ? 'Parent theme' : '<span class="usmd-muted">Inactive</span>' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<div class="usmd-panel">
						<h2>Recent activity</h2>
						<?php self::activity_table( USMD_Sites::activity( $site->id, 50 ) ); ?>
					</div>
				</div>

				<aside class="usmd-side">
					<?php self::client_panel( $site ); ?>
					<?php USMD_Groups::site_panel( $site ); ?>
					<?php USMD_Maintenance::panel( $site ); ?>
					<?php echo USMD_Security::panel_html( $site ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in panel_html(). ?>
					<div class="usmd-panel usmd-shot-panel"
						<?php if ( USMD_Thumbs::browser_mode() ) : ?>
							data-id="<?php echo (int) $site->id; ?>"
							data-thumb-src="<?php echo esc_url( USMD_Thumbs::mshots_url( $site->url ) ); ?>"
							data-thumb-fresh="<?php echo esc_url( USMD_Thumbs::mshots_fresh_url( $site->url ) ); ?>"
							data-thumb-due="<?php echo USMD_Thumbs::is_due( $site ) ? 1 : 0; ?>"
						<?php endif; ?>>
						<?php $thumb = USMD_Thumbs::url( $site ); ?>
						<a href="<?php echo esc_url( $site->url ); ?>" target="_blank" rel="noopener" class="usmd-shot">
							<?php if ( $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( 'Screenshot of ' . $site->name ); ?>" width="800" height="600">
							<?php else : ?>
								<span class="usmd-thumb-empty">No screenshot yet</span>
							<?php endif; ?>
							<span class="usmd-thumb-status" hidden></span>
						</a>
						<div class="usmd-shot-meta">
							<span class="usmd-muted"><?php echo $site->thumb_at ? esc_html( 'Taken ' . self::ago( $site->thumb_at ) ) : ''; ?></span>
							<?php if ( 'off' !== USMD_Thumbs::provider() ) : ?>
								<button type="button" class="button button-small usmd-act" data-act="thumb" data-site="<?php echo (int) $site->id; ?>">Retake</button>
							<?php endif; ?>
						</div>
						<p class="usmd-shot-error"<?php echo $site->thumb_error ? '' : ' hidden'; ?>><?php echo esc_html( $site->thumb_error ? 'Last attempt failed: ' . $site->thumb_error : '' ); ?></p>
					</div>
					<?php USMD_Speed::panel( $site ); ?>
					<div class="usmd-panel">
						<h2>Health</h2>
						<dl class="usmd-dl">
							<dt>WordPress</dt><dd><?php echo esc_html( isset( $core['version'] ) ? $core['version'] : '?' ); ?></dd>
							<dt>PHP</dt><dd><?php echo esc_html( isset( $env['php'] ) ? $env['php'] : '?' ); ?></dd>
							<dt>Database</dt><dd><?php echo esc_html( isset( $env['db'] ) ? $env['db'] : '?' ); ?></dd>
							<dt>SSL</dt><dd>
								<?php
								if ( empty( $ssl['enabled'] ) ) {
									echo '<span class="is-bad">Not using HTTPS</span>';
								} elseif ( ! empty( $ssl['error'] ) ) {
									echo '<span class="is-bad">' . esc_html( $ssl['error'] ) . '</span>';
								} else {
									$d = (int) $ssl['days_left'];
									echo '<span class="' . ( $d < self::SSL_WARN_DAYS ? 'is-bad' : '' ) . '">' . esc_html( $d . ' days left' ) . '</span>';
									echo ! empty( $ssl['issuer'] ) ? '<br><span class="usmd-muted">' . esc_html( $ssl['issuer'] ) . '</span>' : '';
								}
								?>
							</dd>
							<?php foreach ( USMD_Monitor::health_rows( $site ) as $usmd_row ) : ?>
								<dt><?php echo esc_html( $usmd_row[0] ); ?></dt><dd class="<?php echo esc_attr( $usmd_row[2] ? 'is-' . $usmd_row[2] : '' ); ?>"><?php echo esc_html( $usmd_row[1] ); ?></dd>
							<?php endforeach; ?>
							<dt>Admins</dt><dd><?php echo esc_html( isset( $env['admin_count'] ) ? $env['admin_count'] : '?' ); ?></dd>
							<dt>Debug mode</dt><dd><?php echo ! empty( $env['debug'] ) ? '<span class="is-bad">On</span>' : 'Off'; ?></dd>
							<dt>Remote updates</dt><dd><?php echo ( isset( $env['filesystem_method'] ) && 'direct' !== $env['filesystem_method'] ) ? '<span class="is-bad">Blocked (needs FTP)</span>' : 'Available'; ?></dd>
							<dt>Server</dt><dd class="usmd-muted"><?php echo esc_html( isset( $env['server'] ) ? $env['server'] : '' ); ?></dd>
						</dl>
						<?php USMD_Content::site_links( $site ); ?>
					</div>

					<?php if ( ! empty( $int['woocommerce'] ) ) : $wc = $int['woocommerce']; ?>
						<div class="usmd-panel">
							<h2>WooCommerce</h2>
							<dl class="usmd-dl">
								<dt>Version</dt><dd><?php echo esc_html( $wc['version'] ); ?></dd>
								<dt>Orders (30 days)</dt><dd><?php echo esc_html( isset( $wc['orders_30d'] ) ? $wc['orders_30d'] : '?' ); ?></dd>
								<dt>Failed payments</dt><dd class="<?php echo ! empty( $wc['failed_30d'] ) ? 'is-bad' : ''; ?>"><?php echo esc_html( isset( $wc['failed_30d'] ) ? $wc['failed_30d'] : '?' ); ?></dd>
								<dt>Pending payment</dt><dd><?php echo esc_html( isset( $wc['pending_30d'] ) ? $wc['pending_30d'] : '?' ); ?></dd>
							</dl>
							<p class="usmd-woo-links">
								<?php
								$usmd_woo = array(
									'edit.php?post_type=shop_order' => __( 'Orders', 'unstoppable-site-manager' ),
									'edit.php?post_type=product'    => __( 'Products', 'unstoppable-site-manager' ),
									'admin.php?page=wc-admin'       => __( 'Analytics', 'unstoppable-site-manager' ),
									'admin.php?page=wc-status'      => __( 'Status', 'unstoppable-site-manager' ),
									'admin.php?page=wc-settings'    => __( 'Settings', 'unstoppable-site-manager' ),
								);
								foreach ( $usmd_woo as $usmd_path => $usmd_label ) :
									?>
									<a class="button button-small usmd-login" data-site="<?php echo (int) $site->id; ?>" data-redirect="<?php echo esc_attr( $usmd_path ); ?>" href="<?php echo esc_url( trailingslashit( $site->url ) . 'wp-admin/' . $usmd_path ); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Opens the store\'s admin in a new tab, already signed in', 'unstoppable-site-manager' ); ?>"><?php echo esc_html( $usmd_label ); ?> ↗</a>
								<?php endforeach; ?>
							</p>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $int['elementor'] ) ) : $el = $int['elementor']; ?>
						<div class="usmd-panel">
							<h2>Elementor</h2>
							<dl class="usmd-dl">
								<dt>Elementor</dt><dd><?php echo esc_html( $el['version'] ); ?></dd>
								<dt>Elementor Pro</dt><dd><?php echo esc_html( $el['pro_version'] ? $el['pro_version'] : 'Not installed' ); ?></dd>
							</dl>
						</div>
					<?php endif; ?>
				</aside>
			</div>
		</div>
		<?php
	}

	public static function describe( $a ) {
		$d    = is_array( $a->details ) ? $a->details : array();
		$name = ! empty( $d['name'] ) ? $d['name'] : $a->object;
		switch ( $a->type . '.' . $a->action ) {
			case 'report.emailed':
				/* translators: %s: month and recipients. */
				return sprintf( __( 'Mail server accepted the %s', 'unstoppable-site-manager' ), $a->object ) . ( ! empty( $d['auto'] ) ? ' ' . __( '(scheduled)', 'unstoppable-site-manager' ) : '' );
			case 'report.email_failed':
				/* translators: %s: error message. */
				return sprintf( __( 'Scheduled report email failed: %s', 'unstoppable-site-manager' ), $a->object );
			case 'security.vulnerable':
				/* translators: %s: plugin, theme or WordPress name and version. */
				return sprintf( __( 'Known vulnerability found in %s', 'unstoppable-site-manager' ), $a->object );
			case 'core.updated':
				return sprintf( 'Updated WordPress from %s to %s', $d['from'], $d['to'] );
			case 'plugin.updated':
			case 'theme.updated':
				return sprintf( 'Updated %s %s from %s to %s', $a->type, $name, $d['from'], $d['to'] );
			case 'plugin.installed':
			case 'theme.installed':
				return sprintf( 'Installed %s %s %s', $a->type, $name, isset( $d['to'] ) ? $d['to'] : '' );
			case 'plugin.deleted':
			case 'theme.deleted':
				return sprintf( 'Removed %s %s', $a->type, $name );
			case 'plugin.activated':
				return 'Activated plugin ' . $name;
			case 'plugin.deactivated':
				return 'Deactivated plugin ' . $name;
			case 'theme.switched':
				return 'Switched theme to ' . $name;
			case 'user.created':
				return 'New user ' . $a->object . ( ! empty( $d['roles'] ) ? ' (' . implode( ', ', $d['roles'] ) . ')' : '' );
			case 'user.deleted':
				return 'Deleted user ' . $a->object;
			case 'user.admin_login':
				return 'Administrator login: ' . $a->object;
			case 'user.dashboard_login':
				/* translators: %s: username. */
				return sprintf( __( 'Signed in from the dashboard (one-click login) as %s', 'unstoppable-site-manager' ), $a->object );
			case 'uptime.down':
				/* translators: %s: reason. */
				return sprintf( __( 'Site went down: %s', 'unstoppable-site-manager' ), isset( $d['error'] ) ? $d['error'] : '' );
			case 'uptime.up':
				/* translators: %s: duration. */
				return sprintf( __( 'Site back up after %s', 'unstoppable-site-manager' ), USMD_Monitor::duration( isset( $d['down_for'] ) ? $d['down_for'] : 0 ) );
			case 'connector.maintenance_on':
				return ( isset( $d['template'] ) && 'coming_soon' === $d['template'] )
					? __( 'Coming soon page switched on from the dashboard', 'unstoppable-site-manager' )
					: __( 'Maintenance mode switched on from the dashboard', 'unstoppable-site-manager' );
			case 'connector.maintenance_off':
				return __( 'Maintenance / coming soon page switched off from the dashboard', 'unstoppable-site-manager' );
			case 'connector.maintenance_off_here':
				return __( 'Maintenance / coming soon page switched off on the site', 'unstoppable-site-manager' );
			case 'connector.maintenance_ended':
				return __( 'Maintenance / coming soon page ended at its set time', 'unstoppable-site-manager' );
			case 'connector.paired':
				return 'Connected to dashboard';
			case 'security.new_admin':
				/* translators: 1: user name, 2: email. */
				return sprintf( __( 'New administrator account: %1$s %2$s', 'unstoppable-site-manager' ), $a->object, ! empty( $d['email'] ) ? '(' . $d['email'] . ')' : '' );
			case 'connector.reconnected':
				/* translators: %s: site address. */
				return sprintf( __( 'Reconnected with a new connection key (%s)', 'unstoppable-site-manager' ), $a->object );
			case 'connector.unpaired':
				return 'Disconnected from dashboard';
			case 'connector.bulk_connected':
				return __( 'Connected with bulk connect', 'unstoppable-site-manager' );
			case 'bulk.connected':
				/* translators: %s: site address. */
				return sprintf( __( 'Bulk connect: %s connected', 'unstoppable-site-manager' ), $a->object );
			case 'work.note':
				/* translators: %s: task name. */
				return sprintf( __( 'Work note: %s', 'unstoppable-site-manager' ), $a->object );
			case 'security.request_blocked':
				/* translators: %s: IP address. */
				return sprintf( __( 'Blocked a request signed with this dashboard\'s key from %s (not an allowed address)', 'unstoppable-site-manager' ), $a->object );
			case 'security.settings_tightened':
				/* translators: %s: list of changes. */
				return sprintf( __( 'Security settings made stricter from the dashboard: %s', 'unstoppable-site-manager' ), $a->object );
			case 'security.settings_saved':
				return __( 'Connector security settings changed on the site', 'unstoppable-site-manager' );
		}
		return trim( $a->type . ' ' . $a->action . ' ' . $a->object );
	}

	public static function activity_table( $rows ) {
		if ( ! $rows ) {
			echo '<p class="usmd-muted">No activity recorded yet.</p>';
			return;
		}
		echo '<table class="widefat striped usmd-table"><thead><tr><th>When</th><th>What</th><th>By</th></tr></thead><tbody>';
		foreach ( $rows as $a ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( wp_date( 'M j, g:i a', strtotime( $a->created_at . ' UTC' ) ) ),
				esc_html( self::describe( $a ) ),
				esc_html( $a->actor )
			);
		}
		echo '</tbody></table>';
	}

	/* ---------- settings ---------- */

	public static function page_settings() {
		$s = self::settings();
		?>
		<div class="wrap usmd-wrap">
			<h1>Settings</h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p>Saved.</p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="usmd_settings">
				<?php wp_nonce_field( 'usmd_settings' ); ?>
				<h2>Client reports</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="usmd-agency">Agency name</label></th><td><input id="usmd-agency" name="agency_name" class="regular-text" value="<?php echo esc_attr( $s['agency_name'] ); ?>"></td></tr>
					<tr><th><label for="usmd-logo"><?php esc_html_e( 'Logo', 'unstoppable-site-manager' ); ?></label></th><td>
						<div class="usmd-logo-field">
							<img id="usmd-logo-preview" class="usmd-logo-preview" alt="" <?php echo $s['logo_url'] ? 'src="' . esc_url( $s['logo_url'] ) . '"' : 'hidden'; ?>>
							<div class="usmd-logo-controls">
								<?php if ( current_user_can( 'upload_files' ) ) : ?>
									<button type="button" class="button" id="usmd-logo-pick"><?php esc_html_e( 'Choose from Media Library', 'unstoppable-site-manager' ); ?></button>
								<?php endif; ?>
								<button type="button" class="button-link button-link-delete" id="usmd-logo-clear" <?php echo $s['logo_url'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove logo', 'unstoppable-site-manager' ); ?></button>
								<input id="usmd-logo" name="logo_url" type="url" class="large-text" value="<?php echo esc_attr( $s['logo_url'] ); ?>" placeholder="https://yoursite.com/wp-content/uploads/logo.png">
								<p class="usmd-logo-status" id="usmd-logo-status" role="status" aria-live="polite"></p>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'Shown at the top of client reports and report emails. Choose it from the Media Library, or paste the address of the image file itself (ending in .png, .jpg, .webp or .svg).', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Report header', 'unstoppable-site-manager' ); ?></th><td>
						<fieldset>
							<label><input type="radio" name="report_brand" value="both" <?php checked( $s['report_brand'], 'both' ); ?>> <?php esc_html_e( 'Logo and agency name', 'unstoppable-site-manager' ); ?></label><br>
							<label><input type="radio" name="report_brand" value="logo" <?php checked( $s['report_brand'], 'logo' ); ?>> <?php esc_html_e( 'Logo only', 'unstoppable-site-manager' ); ?></label><br>
							<label><input type="radio" name="report_brand" value="name" <?php checked( $s['report_brand'], 'name' ); ?>> <?php esc_html_e( 'Agency name only', 'unstoppable-site-manager' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Top left of reports and report emails. Without a logo URL, the agency name is shown.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><label for="usmd-intro">Report intro</label></th><td><textarea id="usmd-intro" name="report_intro" rows="3" class="large-text"><?php echo esc_textarea( $s['report_intro'] ); ?></textarea></td></tr>
					<tr><th><label for="usmd-report-color"><?php esc_html_e( 'Report accent color', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-report-color" name="report_color" type="color" value="<?php echo esc_attr( sanitize_hex_color( $s['report_color'] ) ? $s['report_color'] : '#1e5aa8' ); ?>"><p class="description"><?php esc_html_e( 'Used for the headings and highlights on client reports. Pick your brand color.', 'unstoppable-site-manager' ); ?></p></td></tr>
					<tr><th><label for="usmd-report-contact"><?php esc_html_e( 'Contact line', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-report-contact" name="report_contact" class="large-text" value="<?php echo esc_attr( $s['report_contact'] ); ?>" placeholder="<?php esc_attr_e( 'Questions? Call 740-555-0100 or email help@youragency.com', 'unstoppable-site-manager' ); ?>"><p class="description"><?php esc_html_e( 'Printed at the bottom of every client report.', 'unstoppable-site-manager' ); ?></p></td></tr>
				</table>
				<h2 id="usmd-report-email-settings"><?php esc_html_e( 'Report emails', 'unstoppable-site-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="usmd-report-day"><?php esc_html_e( 'Send automatically', 'unstoppable-site-manager' ); ?></label></th><td>
						<select id="usmd-report-day" name="report_day">
							<option value="0" <?php selected( 0, (int) $s['report_day'] ); ?>><?php esc_html_e( 'Never (send by hand only)', 'unstoppable-site-manager' ); ?></option>
							<?php for ( $i = 1; $i <= 28; $i++ ) : ?>
								<option value="<?php echo (int) $i; ?>" <?php selected( $i, (int) $s['report_day'] ); ?>><?php echo esc_html( sprintf( /* translators: %s: day of the month, e.g. 1st. */ __( 'On day %s of each month', 'unstoppable-site-manager' ), number_format_i18n( $i ) ) ); ?></option>
							<?php endfor; ?>
						</select>
						<p class="description"><?php esc_html_e( 'From 8 am that day, last month\'s report goes to every client whose site has "Email the monthly report" switched on (on the site page or under Reports). Each report is sent once.', 'unstoppable-site-manager' ); ?></p>
						<p class="description"><strong><?php echo esc_html( USMD_Report_Mail::status_line() ); ?></strong></p>
					</td></tr>
					<tr><th><label for="usmd-agency-email"><?php esc_html_e( 'Your email', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-agency-email" name="agency_email" type="email" class="regular-text" value="<?php echo esc_attr( $s['agency_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"><p class="description"><?php esc_html_e( 'Test reports and your blind copies go here, and it is the From and reply address unless you set others below. Empty: this WordPress site\'s admin email.', 'unstoppable-site-manager' ); ?></p></td></tr>
					<tr><th><label for="usmd-report-subject"><?php esc_html_e( 'Subject', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-report-subject" name="report_subject" class="large-text" value="<?php echo esc_attr( $s['report_subject'] ); ?>"><p class="description"><?php esc_html_e( 'You can use {site}, {month} and {agency}.', 'unstoppable-site-manager' ); ?></p></td></tr>
					<tr><th><label for="usmd-report-from-name"><?php esc_html_e( 'From name', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-report-from-name" name="report_from_name" class="regular-text" value="<?php echo esc_attr( $s['report_from_name'] ); ?>" placeholder="<?php echo esc_attr( $s['agency_name'] ); ?>"></td></tr>
					<tr><th><label for="usmd-report-from-email"><?php esc_html_e( 'From email', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-report-from-email" name="report_from_email" type="email" class="regular-text" value="<?php echo esc_attr( $s['report_from_email'] ); ?>" placeholder="<?php echo esc_attr( self::agency_email() ); ?>"><p class="description"><?php esc_html_e( 'Use an address on this site\'s domain so the email isn\'t marked as spam. For reliable delivery, send this site\'s mail through an SMTP plugin.', 'unstoppable-site-manager' ); ?></p></td></tr>
					<tr><th><label for="usmd-report-reply"><?php esc_html_e( 'Replies go to', 'unstoppable-site-manager' ); ?></label></th><td><input id="usmd-report-reply" name="report_reply_to" type="email" class="regular-text" value="<?php echo esc_attr( $s['report_reply_to'] ); ?>" placeholder="<?php echo esc_attr( self::agency_email() ); ?>"></td></tr>
					<tr><th><?php esc_html_e( 'Copy for you', 'unstoppable-site-manager' ); ?></th><td><label><input type="checkbox" name="report_bcc_me" value="1" <?php checked( ! empty( $s['report_bcc_me'] ) ); ?>> <?php echo esc_html( sprintf( /* translators: %s: email address. */ __( 'Send me a blind copy of every report (%s)', 'unstoppable-site-manager' ), self::agency_email() ) ); ?></label></td></tr>
					<tr><th><?php esc_html_e( 'Time spent', 'unstoppable-site-manager' ); ?></th><td><label><input type="checkbox" name="report_time" value="1" <?php checked( ! empty( $s['report_time'] ) ); ?>> <?php esc_html_e( 'Show the time spent on each task in client reports', 'unstoppable-site-manager' ); ?></label><p class="description"><?php esc_html_e( 'Off: time you enter on work notes is only for you (totals per client are on the Clients screen).', 'unstoppable-site-manager' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'What reports include', 'unstoppable-site-manager' ); ?></th><td>
						<fieldset class="usmd-report-parts">
							<legend class="screen-reader-text"><?php esc_html_e( 'What reports include', 'unstoppable-site-manager' ); ?></legend>
							<?php foreach ( USMD_Report::parts() as $usmd_k => $usmd_label ) : ?>
								<label><input type="checkbox" name="report_show[]" value="<?php echo esc_attr( $usmd_k ); ?>" <?php checked( USMD_Report::shows( $s, $usmd_k ) ); ?>> <?php echo esc_html( $usmd_label ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Unticked parts are left out of every client report, on screen and by email. A health line you leave out also doesn\'t count toward the report\'s overall verdict. Your own note for the month is always included.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
				</table>
				<h2 id="usmd-vuln-settings"><?php esc_html_e( 'Vulnerability checks', 'unstoppable-site-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Check for known vulnerabilities', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="vuln_scan" value="1" <?php checked( ! empty( $s['vuln_scan'] ) ); ?>> <?php esc_html_e( 'Check every site\'s plugins, themes and WordPress version against the WPVulnerability database', 'unstoppable-site-manager' ); ?></label>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to the WPVulnerability website. */
								esc_html__( 'Free, no account needed. Plugin and theme names and versions are sent to %s (never your client sites\' addresses). Each item is looked up once and the answer kept for 12 hours. Sites are checked when they are refreshed and when they report in.', 'unstoppable-site-manager' ),
								'<a href="https://www.wpvulnerability.com/" target="_blank" rel="noopener">WPVulnerability</a>'
							);
							?>
						</p>
					</td></tr>
				</table>
				<h2 id="usmd-branding-settings"><?php esc_html_e( 'Client site admin footer', 'unstoppable-site-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="usmd-footer-text"><?php esc_html_e( 'Footer text', 'unstoppable-site-manager' ); ?></label></th><td>
						<input id="usmd-footer-text" name="footer_text" class="regular-text" maxlength="120" value="<?php echo esc_attr( $s['footer_text'] ); ?>" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: agency name. */ __( 'Website care by %s', 'unstoppable-site-manager' ), $s['agency_name'] ) ); ?>">
						<p class="description"><?php esc_html_e( 'Shown at the bottom of your client sites\' admin screens instead of "Thank you for creating with WordPress". Only in wp-admin, never on the public site. Leave empty to keep the WordPress text. Needs Unstoppable Site Connector 0.7.0 or newer; each site\'s administrators can switch it off on their side. Clients can have their own text on the Clients screen.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><label for="usmd-footer-url"><?php esc_html_e( 'Footer link', 'unstoppable-site-manager' ); ?></label></th><td>
						<input id="usmd-footer-url" name="footer_url" type="url" class="regular-text" value="<?php echo esc_attr( $s['footer_url'] ); ?>" placeholder="https://youragency.com">
						<p class="description"><?php esc_html_e( 'Optional. The footer text links here.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><label for="usmd-connector-name"><?php esc_html_e( 'Connector shown as', 'unstoppable-site-manager' ); ?></label></th><td>
						<input id="usmd-connector-name" name="connector_name" class="regular-text" maxlength="60" value="<?php echo esc_attr( $s['connector_name'] ); ?>" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: agency name. */ __( 'Website Care by %s', 'unstoppable-site-manager' ), $s['agency_name'] ) ); ?>">
						<p class="description"><?php esc_html_e( 'Optional. The name the connector has in your client sites\' plugin list and Tools menu. It stays listed and visible like any plugin, and its description still says Unstoppable Site Connector, so site owners can always find it. Leave empty to keep its own name. Needs Unstoppable Site Connector 0.10.0; each site can switch branding off.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
				</table>
				<h2 id="usmd-watch"><?php esc_html_e( 'Background checks and daily email', 'unstoppable-site-manager' ); ?></h2>
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
				<?php $usmd_digest_msg = isset( $_GET['digest'] ) ? sanitize_key( $_GET['digest'] ) : ''; ?>
				<?php if ( 'sent' === $usmd_digest_msg ) : ?>
					<div class="notice notice-success inline"><p>
						<?php
						/* translators: %s: email address. */
						echo esc_html( sprintf( __( 'Test email sent to %s.', 'unstoppable-site-manager' ), USMD_Watch::recipient() ) );
						?>
					</p></div>
				<?php elseif ( 'failed' === $usmd_digest_msg ) : ?>
					<div class="notice notice-error inline"><p><?php esc_html_e( 'WordPress could not send the email. Check this site\'s mail setup (an SMTP plugin usually fixes this).', 'unstoppable-site-manager' ); ?></p></div>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Background update check', 'unstoppable-site-manager' ); ?></th><td>
						<fieldset>
							<label><input type="radio" name="bg_check" value="daily" <?php checked( $s['bg_check'], 'daily' ); ?>> <?php esc_html_e( 'Daily, finished before your morning email', 'unstoppable-site-manager' ); ?></label><br>
							<label><input type="radio" name="bg_check" value="6h" <?php checked( $s['bg_check'], '6h' ); ?>> <?php esc_html_e( 'Every 6 hours', 'unstoppable-site-manager' ); ?></label><br>
							<label><input type="radio" name="bg_check" value="off" <?php checked( $s['bg_check'], 'off' ); ?>> <?php esc_html_e( 'Off (sites still report in every hour)', 'unstoppable-site-manager' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Runs the same fresh check as "Refresh now" on every site, one at a time, while you are away. No browser tab needs to be open. Sites already report every hour, but WordPress only asks WordPress.org for new versions about twice a day; this catches new releases and security fixes sooner.', 'unstoppable-site-manager' ); ?></p>
						<?php
						$usmd_bg_last = (int) get_option( USMD_Watch::OPT_LAST );
						if ( $usmd_bg_last ) :
							?>
							<p class="description">
								<?php
								/* translators: %s: time ago. */
								echo esc_html( sprintf( __( 'Last background check started %s ago.', 'unstoppable-site-manager' ), human_time_diff( $usmd_bg_last ) ) );
								?>
							</p>
						<?php endif; ?>
					</td></tr>
					<tr><th><?php esc_html_e( 'Daily email', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="digest" value="1" <?php checked( ! empty( $s['digest'] ) ); ?>> <?php esc_html_e( 'Email me once a day with what needs attention', 'unstoppable-site-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Known vulnerabilities, sites not answering, SSL certificates expiring within 14 days, sites left in maintenance mode for over a day, and pending updates. No email on days when there is nothing to report.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><label for="usmd-digest-hour"><?php esc_html_e( 'Send at', 'unstoppable-site-manager' ); ?></label></th><td>
						<select id="usmd-digest-hour" name="digest_hour">
							<?php for ( $usmd_h = 0; $usmd_h < 24; $usmd_h++ ) : ?>
								<option value="<?php echo (int) $usmd_h; ?>" <?php selected( (int) $s['digest_hour'], $usmd_h ); ?>><?php echo esc_html( wp_date( get_option( 'time_format' ), gmmktime( $usmd_h, 0, 0, 1, 1, 2024 ), new DateTimeZone( 'UTC' ) ) ); ?></option>
							<?php endfor; ?>
						</select>
						<p class="description">
							<?php
							/* translators: %s: time zone name. */
							echo esc_html( sprintf( __( 'This site\'s time zone (%s). The daily background check starts three hours earlier.', 'unstoppable-site-manager' ), wp_timezone_string() ) );
							?>
						</p>
					</td></tr>
					<tr><th><label for="usmd-digest-email"><?php esc_html_e( 'Send to', 'unstoppable-site-manager' ); ?></label></th><td>
						<input id="usmd-digest-email" name="digest_email" type="email" class="regular-text" value="<?php echo esc_attr( $s['digest_email'] ); ?>" placeholder="<?php echo esc_attr( USMD_Admin::agency_email() ); ?>">
						<p class="description"><?php esc_html_e( 'Leave empty to use your email from Client reports.', 'unstoppable-site-manager' ); ?></p>
						<p><button type="submit" class="button" form="usmd-digest-test"><?php esc_html_e( 'Send a test email now', 'unstoppable-site-manager' ); ?></button></p>
					</td></tr>
				</table>
				<h2 id="usmd-monitor"><?php esc_html_e( 'Uptime and expiry alerts', 'unstoppable-site-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Uptime monitoring', 'unstoppable-site-manager' ); ?></th><td>
						<select name="uptime" aria-label="<?php esc_attr_e( 'Uptime check interval', 'unstoppable-site-manager' ); ?>">
							<option value="5" <?php selected( $s['uptime'], '5' ); ?>><?php esc_html_e( 'Every 5 minutes', 'unstoppable-site-manager' ); ?></option>
							<option value="15" <?php selected( $s['uptime'], '15' ); ?>><?php esc_html_e( 'Every 15 minutes', 'unstoppable-site-manager' ); ?></option>
							<option value="30" <?php selected( $s['uptime'], '30' ); ?>><?php esc_html_e( 'Every 30 minutes', 'unstoppable-site-manager' ); ?></option>
							<option value="off" <?php selected( $s['uptime'], 'off' ); ?>><?php esc_html_e( 'Off', 'unstoppable-site-manager' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'The dashboard loads each client site\'s home page, a few at a time. A site that keeps failing (no answer or a server error) is marked Down. A 503 while a site is in maintenance mode counts as up. If most sites fail at once, the problem is this dashboard\'s own connection and no alerts are sent.', 'unstoppable-site-manager' ); ?></p>
						<label><input type="checkbox" name="uptime_alerts" value="1" <?php checked( ! empty( $s['uptime_alerts'] ) ); ?>> <?php esc_html_e( 'Email me when a site goes down and when it is back up', 'unstoppable-site-manager' ); ?></label>
						<p>
							<label for="usmd-uptime-grace"><?php esc_html_e( 'Count a site as down after it has failed for', 'unstoppable-site-manager' ); ?></label>
							<select id="usmd-uptime-grace" name="uptime_grace">
								<?php foreach ( array( 5, 10, 15, 30 ) as $usmd_g ) : ?>
									<option value="<?php echo (int) $usmd_g; ?>" <?php selected( (int) $s['uptime_grace'], $usmd_g ); ?>><?php echo esc_html( sprintf( /* translators: %d: minutes. */ __( '%d minutes', 'unstoppable-site-manager' ), $usmd_g ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p class="description"><?php esc_html_e( 'Before counting a failure, the dashboard checks again with more time and, if the home page still doesn\'t load, asks the site\'s connector directly. A site whose WordPress answers is never reported as down.', 'unstoppable-site-manager' ); ?></p>
						<?php $usmd_net = (int) get_option( USMD_Monitor::OPT_NET ); ?>
						<?php if ( $usmd_net && time() - $usmd_net < DAY_IN_SECONDS ) : ?>
							<p class="description is-bad">
								<?php
								/* translators: %s: time ago. */
								echo esc_html( sprintf( __( 'Most sites failed at once %s ago, so that check was treated as a problem with this dashboard\'s connection and skipped.', 'unstoppable-site-manager' ), human_time_diff( $usmd_net ) ) );
								?>
							</p>
						<?php endif; ?>
					</td></tr>
					<tr><th><?php esc_html_e( 'SSL certificates', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="expiry_alerts" value="1" <?php checked( ! empty( $s['expiry_alerts'] ) ); ?>> <?php esc_html_e( 'Email me before certificates (and domains, if checked below) expire', 'unstoppable-site-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Once a day the dashboard reads each site\'s certificate the way a visitor\'s browser does, so an expiring certificate is caught even when the site can\'t report in. Emails at 14, 7, 3 and 1 days, and if it expires; they start again after a renewal.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Domain expiry', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="domain_check" value="1" <?php checked( ! empty( $s['domain_check'] ) ); ?>> <?php esc_html_e( 'Look up when each client\'s domain registration expires', 'unstoppable-site-manager' ); ?></label>
						<p class="description"><strong><?php esc_html_e( 'Off unless you turn it on.', 'unstoppable-site-manager' ); ?></strong> <?php esc_html_e( 'Once a week (daily in the last 30 days), each domain name is looked up in public registry data (RDAP) through rdap.org, which passes the request to the domain\'s registry. Only the domain name is sent. Emails at 30, 14, 7 and 1 days. Some country domains have no RDAP service; those show "not available".', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
				</table>
				<h2 id="usmd-speed-settings"><?php esc_html_e( 'Page speed', 'unstoppable-site-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Weekly speed check', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="speed_check" value="1" <?php checked( ! empty( $s['speed_check'] ) ); ?>> <?php esc_html_e( 'Check each site\'s home page speed with Google PageSpeed Insights once a week', 'unstoppable-site-manager' ); ?></label>
						<p class="description"><strong><?php esc_html_e( 'Off unless you turn it on.', 'unstoppable-site-manager' ); ?></strong> <?php esc_html_e( 'Each client site\'s home page address (nothing else) is sent to Google PageSpeed Insights, which loads the page as a phone would and returns a score from 0 to 100. The score shows on each site, in client reports, and in the daily email when it drops. A few sites are checked each hour, so every site is checked about once a week.', 'unstoppable-site-manager' ); ?></p>
						<p class="description"><?php esc_html_e( 'No key needed: without a key of your own, checks go through the free Unstoppable Solutions relay, which asks Google with its key and passes back only the score and timings. Each dashboard gets a fair daily share.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><label for="usmd-speed-key"><?php esc_html_e( 'Your own Google API key', 'unstoppable-site-manager' ); ?></label></th><td>
						<input id="usmd-speed-key" name="speed_key" class="regular-text code" value="<?php echo esc_attr( $s['speed_key'] ); ?>" autocomplete="off" spellcheck="false">
						<p class="description"><?php esc_html_e( 'Optional. With your own key the dashboard asks Google directly, with no relay in between and your own allowance of 25,000 checks a day. It is free and takes about two minutes:', 'unstoppable-site-manager' ); ?></p>
						<ol class="description usmd-steps">
							<li><?php esc_html_e( 'Open the Google Cloud console and sign in with a Google account.', 'unstoppable-site-manager' ); ?> <a href="https://console.cloud.google.com/apis/library/pagespeedonline.googleapis.com" target="_blank" rel="noopener"><?php esc_html_e( 'PageSpeed Insights API ↗', 'unstoppable-site-manager' ); ?></a></li>
							<li><?php esc_html_e( 'Create a project if asked, then click Enable.', 'unstoppable-site-manager' ); ?></li>
							<li><?php esc_html_e( 'Go to APIs & Services > Credentials > Create credentials > API key, and paste the key here.', 'unstoppable-site-manager' ); ?></li>
						</ol>
						<?php if ( ! empty( $s['speed_check'] ) && ! USMD_Speed::can_check() ) : ?>
							<p class="description is-bad"><?php esc_html_e( 'Speed checks are on but will not run until you add a key.', 'unstoppable-site-manager' ); ?></p>
						<?php endif; ?>
					</td></tr>
				</table>
				<h2>Screenshots</h2>
				<table class="form-table" role="presentation">
					<tr><th>Screenshot service</th><td>
						<fieldset>
							<label><input type="radio" name="thumb_provider" value="mshots" <?php checked( $s['thumb_provider'], 'mshots' ); ?>> WordPress.com mShots <span class="usmd-muted">(free, no account; taken by your browser while the dashboard is open)</span></label><br>
							<label><input type="radio" name="thumb_provider" value="custom" <?php checked( $s['thumb_provider'], 'custom' ); ?>> Another service (URL below)</label><br>
							<label><input type="radio" name="thumb_provider" value="off" <?php checked( $s['thumb_provider'], 'off' ); ?>> Off</label>
						</fieldset>
						<p class="description"><strong>Off unless you turn it on.</strong> When on, the address of each client site is sent to the service you choose (WordPress.com for mShots), which visits the home page and takes the picture, so it only sees what a public visitor sees. Screenshots refresh weekly. Nothing is sent while this is off.</p>
						<p><button type="button" class="button" id="usmd-thumb-test" data-mshots="<?php echo esc_url( USMD_Thumbs::mshots_url( 'https://wordpress.org/' ) ); ?>">Test screenshot service</button> <span id="usmd-thumb-test-result" class="usmd-test-result"></span></p>
					</td></tr>
					<tr><th><label for="usmd-thumb-tpl">Service URL</label></th><td>
						<input id="usmd-thumb-tpl" name="thumb_template" class="large-text code" value="<?php echo esc_attr( $s['thumb_template'] ); ?>" placeholder="https://screenshot-service.example/capture?key=YOUR_KEY&amp;url={url}">
						<p class="description">For "Another service": paste your provider's screenshot URL with <code>{url}</code> where the site address goes. It must return a JPEG, PNG or WebP image.</p>
					</td></tr>
				</table>
				<h2><?php esc_html_e( 'Menu', 'unstoppable-site-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Menu position', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="menu_high" value="1" <?php checked( ! empty( $s['menu_high'] ) ); ?>> <?php esc_html_e( 'Show Unstoppable Site Manager near the top of the admin menu, just below Comments', 'unstoppable-site-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off by default: WordPress then lists it after other plugins\' menus. Only changes this dashboard\'s own admin menu.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
					<tr><th><?php esc_html_e( 'Top toolbar', 'unstoppable-site-manager' ); ?></th><td>
						<label><input type="checkbox" name="admin_bar" value="1" <?php checked( ! empty( $s['admin_bar'] ) ); ?>> <?php esc_html_e( 'Show Site Manager in the black toolbar at the top, with the number of updates waiting', 'unstoppable-site-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Only for people allowed to use the dashboard. The dropdown links to Sites, Plugins, Clients, Add Site, Reports and Settings, and shows sites that need attention.', 'unstoppable-site-manager' ); ?></p>
					</td></tr>
				</table>
				<h2>Connection details</h2>
				<table class="form-table" role="presentation">
					<tr><th>Push URL</th><td><code><?php echo esc_html( USMD_Receiver::push_url() ); ?></code><p class="description">Client sites send their reports here. It must be reachable from the internet on port 80, 443 or 8080.</p></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<form id="usmd-digest-test" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="usmd_digest_test">
				<?php wp_nonce_field( 'usmd_digest_test' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_settings() {
		if ( ! current_user_can( USMD_Security::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'usmd_settings' );
		$was_uptime = self::settings()['uptime'];
		update_option(
			'usmd_settings',
			array(
				'agency_name'  => isset( $_POST['agency_name'] ) ? sanitize_text_field( wp_unslash( $_POST['agency_name'] ) ) : '',
				'logo_url'     => isset( $_POST['logo_url'] ) ? esc_url_raw( wp_unslash( $_POST['logo_url'] ) ) : '',
				'report_brand' => isset( $_POST['report_brand'] ) && in_array( $_POST['report_brand'], array( 'both', 'logo', 'name' ), true ) ? sanitize_key( $_POST['report_brand'] ) : 'logo',
				'report_intro'   => isset( $_POST['report_intro'] ) ? sanitize_textarea_field( wp_unslash( $_POST['report_intro'] ) ) : '',
				'report_color'   => isset( $_POST['report_color'] ) && sanitize_hex_color( wp_unslash( $_POST['report_color'] ) ) ? sanitize_hex_color( wp_unslash( $_POST['report_color'] ) ) : '#1e5aa8',
				'report_contact' => isset( $_POST['report_contact'] ) ? sanitize_text_field( wp_unslash( $_POST['report_contact'] ) ) : '',
				'vuln_scan'      => empty( $_POST['vuln_scan'] ) ? 0 : 1,
				'report_day'        => isset( $_POST['report_day'] ) ? min( 28, max( 0, absint( $_POST['report_day'] ) ) ) : 1,
				'report_subject'    => isset( $_POST['report_subject'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['report_subject'] ) ) ) ? sanitize_text_field( wp_unslash( $_POST['report_subject'] ) ) : '{site}: Website Care Report for {month}',
				'report_from_name'  => isset( $_POST['report_from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['report_from_name'] ) ) : '',
				'report_from_email' => isset( $_POST['report_from_email'] ) ? sanitize_email( wp_unslash( $_POST['report_from_email'] ) ) : '',
				'report_reply_to'   => isset( $_POST['report_reply_to'] ) ? sanitize_email( wp_unslash( $_POST['report_reply_to'] ) ) : '',
				'report_bcc_me'     => empty( $_POST['report_bcc_me'] ) ? 0 : 1,
				'report_time'       => empty( $_POST['report_time'] ) ? 0 : 1,
				// Checked boxes are the parts to show; everything else in the list is hidden.
				'report_hide'       => array_values( array_diff( array_keys( USMD_Report::parts() ), isset( $_POST['report_show'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['report_show'] ) ) : array() ) ),
				'agency_email'      => isset( $_POST['agency_email'] ) ? sanitize_email( wp_unslash( $_POST['agency_email'] ) ) : '',
				'thumb_provider' => isset( $_POST['thumb_provider'] ) && in_array( $_POST['thumb_provider'], array( 'mshots', 'custom', 'off' ), true ) ? sanitize_key( $_POST['thumb_provider'] ) : 'off',
				'thumb_template' => isset( $_POST['thumb_template'] ) ? esc_url_raw( str_replace( '{url}', 'USMDURLTOKEN', sanitize_text_field( wp_unslash( $_POST['thumb_template'] ) ) ) ) : '',
				'footer_text'    => isset( $_POST['footer_text'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['footer_text'] ) ), 0, 120 ) : '',
				'footer_url'     => isset( $_POST['footer_url'] ) ? esc_url_raw( wp_unslash( $_POST['footer_url'] ), array( 'https', 'http' ) ) : '',
				'connector_name' => isset( $_POST['connector_name'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['connector_name'] ) ), 0, 60 ) : '',
				'bg_check'       => isset( $_POST['bg_check'] ) && in_array( $_POST['bg_check'], array( 'daily', '6h', 'off' ), true ) ? sanitize_key( $_POST['bg_check'] ) : 'daily',
				'digest'         => empty( $_POST['digest'] ) ? 0 : 1,
				'digest_email'   => isset( $_POST['digest_email'] ) ? sanitize_email( wp_unslash( $_POST['digest_email'] ) ) : '',
				'digest_hour'    => isset( $_POST['digest_hour'] ) ? min( 23, absint( $_POST['digest_hour'] ) ) : 7,
				'uptime'         => isset( $_POST['uptime'] ) && in_array( $_POST['uptime'], array( '5', '15', '30', 'off' ), true ) ? sanitize_key( $_POST['uptime'] ) : '5',
				'uptime_alerts'  => empty( $_POST['uptime_alerts'] ) ? 0 : 1,
				'uptime_grace'   => isset( $_POST['uptime_grace'] ) && in_array( (int) $_POST['uptime_grace'], array( 5, 10, 15, 30 ), true ) ? (int) $_POST['uptime_grace'] : 10,
				'expiry_alerts'  => empty( $_POST['expiry_alerts'] ) ? 0 : 1,
				'domain_check'   => empty( $_POST['domain_check'] ) ? 0 : 1,
				'menu_high'      => empty( $_POST['menu_high'] ) ? 0 : 1,
				'admin_bar'      => empty( $_POST['admin_bar'] ) ? 0 : 1,
				'speed_check'    => empty( $_POST['speed_check'] ) ? 0 : 1,
				'speed_key'      => isset( $_POST['speed_key'] ) ? substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['speed_key'] ) ) ), 0, 100 ) : '',
			)
		);
		// esc_url_raw would mangle the {url} placeholder, so it's swapped out and back.
		$saved                   = get_option( 'usmd_settings' );
		$saved['thumb_template'] = str_replace( 'USMDURLTOKEN', '{url}', $saved['thumb_template'] );
		update_option( 'usmd_settings', $saved );
		if ( ! empty( $saved['vuln_scan'] ) ) {
			// Just switched on (or still on): check every site in the background, a few seconds apart.
			$i = 0;
			foreach ( USMD_Sites::all() as $site ) {
				if ( ! wp_next_scheduled( USMD_Vulns::HOOK, array( (int) $site->id ) ) ) {
					wp_schedule_single_event( time() + 10 + 5 * $i++, USMD_Vulns::HOOK, array( (int) $site->id ) );
				}
			}
		}
		if ( 'off' === $was_uptime && 'off' !== $saved['uptime'] ) {
			// Monitoring switched back on: uptime figures start from now, not from before the gap.
			update_option( 'usmd_uptime_since', time(), false );
			delete_option( USMD_Monitor::OPT_UPTIME );
		}
		USMD_Branding::queue_all(); // Send changed admin footer branding to the sites it affects.
		wp_safe_redirect( admin_url( 'admin.php?page=usmd-settings&saved=1' ) );
		exit;
	}
}
