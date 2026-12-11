<?php
/**
 * Team inbox: a plain front-end page where agents answer chats without wp-admin.
 *
 * @package WP_Live_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPLC_Inbox
 */
class WPLC_Inbox {

	const QUERY_VAR  = 'wplc_inbox';
	const SLUG_OPTION = 'wplc_inbox_slug';

	/**
	 * Hook the page and its assets.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ) );
	}

	/**
	 * Settings for the inbox page, with safe fallbacks.
	 *
	 * @return array
	 */
	private static function options() {
		$settings = WPLC_DB::get_settings();

		$slug = isset( $settings['inbox_slug'] ) ? sanitize_title( $settings['inbox_slug'] ) : '';

		return array(
			'enabled'     => ! empty( $settings['inbox_enabled'] ),
			'slug'        => '' !== $slug ? $slug : 'wplc-inbox',
			'title'       => isset( $settings['inbox_title'] ) && '' !== trim( (string) $settings['inbox_title'] ) ? (string) $settings['inbox_title'] : __( 'Team inbox', 'wp-live-chat' ),
			'intro'       => isset( $settings['inbox_intro'] ) ? (string) $settings['inbox_intro'] : '',
			'access'      => isset( $settings['inbox_access'] ) && 'admins' === $settings['inbox_access'] ? 'admins' : 'agents',
			'show_leads'  => ! empty( $settings['inbox_show_leads'] ),
			'accent'      => $settings['accent_color'],
		);
	}

	/**
	 * Public address of the inbox page.
	 *
	 * @return string
	 */
	public static function url() {
		$options = self::options();

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
		}

		return home_url( '/' . $options['slug'] . '/' );
	}

	/**
	 * Register the rewrite rule and flush it when the slug changes.
	 *
	 * @return void
	 */
	public static function register_rewrite() {
		$options = self::options();

		add_rewrite_rule( '^' . preg_quote( $options['slug'], '/' ) . '/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );

		$stored = (string) get_option( self::SLUG_OPTION, '' );

		if ( $stored !== $options['slug'] ) {
			update_option( self::SLUG_OPTION, $options['slug'], false );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Let WordPress keep the inbox query var.
	 *
	 * @param array $vars Public query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Render the inbox instead of the theme when the page is requested.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}

		$options = self::options();

		nocache_headers();

		if ( ! $options['enabled'] ) {
			self::render_notice(
				__( 'The team inbox is switched off', 'wp-live-chat' ),
				__( 'An administrator can switch it back on under Live Chat → Settings → Team inbox.', 'wp-live-chat' ),
				$options
			);
			exit;
		}

		if ( ! is_user_logged_in() ) {
			self::render_login( $options );
			exit;
		}

		$allowed = 'admins' === $options['access']
			? current_user_can( 'manage_options' )
			: ( current_user_can( 'wplc_manage_chats' ) || current_user_can( 'manage_options' ) );

		if ( ! $allowed ) {
			self::render_notice(
				__( 'This inbox is for the chat team', 'wp-live-chat' ),
				__( 'Ask an administrator to give your account chat access under Live Chat → Settings → Agents.', 'wp-live-chat' ),
				$options
			);
			exit;
		}

		self::render_app( $options );
		exit;
	}

	/**
	 * Shared document head for the standalone pages.
	 *
	 * @param string $title Page title.
	 * @param array  $options Inbox options.
	 * @return void
	 */
	private static function head( $title, $options ) {
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $title ); ?></title>
	<?php wp_enqueue_style( 'wplc-inbox', WPLC_URL . 'assets/css/inbox.css', array(), WPLC_VERSION ); ?>
	<?php wp_print_styles( array( 'wplc-inbox' ) ); ?>
	<style>.wi-page{--wi-accent:<?php echo esc_attr( $options['accent'] ); ?>;}</style>
</head>
<body class="wi-body">
	<?php
	}

	/**
	 * Close the document.
	 *
	 * @return void
	 */
	private static function foot() {
		wp_print_scripts( array( 'wplc-inbox' ) );
		?>
</body>
</html>
		<?php
	}

	/**
	 * Logo mark used on the login and inbox screens.
	 *
	 * @param array $options Inbox options.
	 * @return void
	 */
	private static function brand( $options ) {
		?>
		<div class="wi-brand">
			<span class="wi-brand-mark" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="18" height="18"><path d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2H9l-5 4V7a2 2 0 012-2z" fill="currentColor"/></svg>
			</span>
			<span class="wi-brand-text">
				<strong><?php echo esc_html( $options['title'] ); ?></strong>
				<span><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></span>
			</span>
		</div>
		<?php
	}

	/**
	 * Login screen for visitors who are not signed in.
	 *
	 * @param array $options Inbox options.
	 * @return void
	 */
	private static function render_login( $options ) {
		self::head( $options['title'], $options );
		?>
		<main class="wi-center">
			<div class="wi-card">
				<?php self::brand( $options ); ?>

				<h1><?php esc_html_e( 'Sign in to reply', 'wp-live-chat' ); ?></h1>
				<p class="wi-lead"><?php esc_html_e( 'This page is for the chat team. Use your WordPress account.', 'wp-live-chat' ); ?></p>

				<?php
				wp_login_form(
					array(
						'redirect'       => self::url(),
						'label_username' => __( 'Email or username', 'wp-live-chat' ),
						'label_password' => __( 'Password', 'wp-live-chat' ),
						'label_remember' => __( 'Keep me signed in', 'wp-live-chat' ),
						'label_log_in'   => __( 'Sign in', 'wp-live-chat' ),
						'remember'       => true,
						'value_remember' => true,
					)
				);
				?>

				<p class="wi-fine">
					<a href="<?php echo esc_url( wp_lostpassword_url( self::url() ) ); ?>"><?php esc_html_e( 'Forgot your password?', 'wp-live-chat' ); ?></a>
				</p>
			</div>
			<p class="wi-foot-note"><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></p>
		</main>
		<?php
		self::foot();
	}

	/**
	 * Message screen for a closed inbox or a user without access.
	 *
	 * @param string $title   Heading.
	 * @param string $message Line under the heading.
	 * @param array  $options Inbox options.
	 * @return void
	 */
	private static function render_notice( $title, $message, $options ) {
		self::head( $title, $options );
		?>
		<main class="wi-center">
			<div class="wi-card">
				<?php self::brand( $options ); ?>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p class="wi-lead"><?php echo esc_html( $message ); ?></p>
				<p class="wi-fine">
					<?php if ( is_user_logged_in() ) : ?>
						<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign out', 'wp-live-chat' ); ?></a>
					<?php else : ?>
						<a href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Sign in', 'wp-live-chat' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		</main>
		<?php
		self::foot();
	}

	/**
	 * The inbox itself.
	 *
	 * @param array $options Inbox options.
	 * @return void
	 */
	private static function render_app( $options ) {
		$settings = WPLC_DB::get_settings();
		$user     = wp_get_current_user();
		$stages   = WPLC_DB::lead_statuses();
		$admin    = current_user_can( 'manage_options' );

		WPLC_Presence::record();

		wp_enqueue_script( 'wplc-inbox', WPLC_URL . 'assets/js/inbox.js', array(), WPLC_VERSION, true );

		wp_localize_script(
			'wplc-inbox',
			'WPLC_INBOX',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wplc_admin' ),
				'pollEvery'    => max( 3, (int) $settings['poll_interval'] ) * 1000,
				'sound'        => empty( $settings['admin_sound'] ) ? 0 : 1,
				'quickReplies' => self::quick_replies( $settings ),
				'i18n'         => array(
					'error'          => __( 'Something went wrong. Please try again.', 'wp-live-chat' ),
					'empty'          => __( 'No conversations yet. New chats appear here on their own.', 'wp-live-chat' ),
					'pick'           => __( 'Pick a conversation on the left to start replying.', 'wp-live-chat' ),
					'close'          => __( 'Close chat', 'wp-live-chat' ),
					'reopen'         => __( 'Reopen chat', 'wp-live-chat' ),
					'closed'         => __( 'Closed', 'wp-live-chat' ),
					'you'            => $user->display_name ? $user->display_name : __( 'You', 'wp-live-chat' ),
					'visitor'        => __( 'Visitor', 'wp-live-chat' ),
					'typing'         => __( '%s is typing…', 'wp-live-chat' ),
					'online'         => __( 'You are online', 'wp-live-chat' ),
					'away'           => __( 'Your seat is away', 'wp-live-chat' ),
					'name'           => __( 'Lead stage', 'wp-live-chat' ),
					'quick'          => __( 'Quick replies', 'wp-live-chat' ),
					'soundOn'        => __( 'Mute sound', 'wp-live-chat' ),
					'soundOff'       => __( 'Unmute sound', 'wp-live-chat' ),
					'placeholder'    => __( 'Write a reply…', 'wp-live-chat' ),
					'send'           => __( 'Send reply', 'wp-live-chat' ),
					'notRated'       => __( 'Not rated', 'wp-live-chat' ),
				),
			)
		);

		self::head( $options['title'], $options );
		?>
		<div class="wi-page" id="wi-app">
			<header class="wi-top">
				<?php self::brand( $options ); ?>

				<div class="wi-top-right">
					<span class="wi-presence" id="wi-presence">
						<span class="wi-dot" aria-hidden="true"></span>
						<span id="wi-presence-text"><?php esc_html_e( 'Checking…', 'wp-live-chat' ); ?></span>
					</span>

					<button type="button" class="wi-icon-btn" id="wi-sound" aria-pressed="true" title="<?php esc_attr_e( 'Mute sound', 'wp-live-chat' ); ?>">
						<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M16 8.5a5 5 0 010 7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
						<span class="screen-reader-text"><?php esc_html_e( 'Sound', 'wp-live-chat' ); ?></span>
					</button>

					<?php if ( $admin ) : ?>
						<a class="wi-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wplc-settings#wplc-inbox' ) ); ?>"><?php esc_html_e( 'Settings', 'wp-live-chat' ); ?></a>
					<?php endif; ?>
					<a class="wi-link" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sign out', 'wp-live-chat' ); ?></a>
				</div>
			</header>

			<main class="wi-layout">
				<aside class="wi-list-pane" aria-label="<?php esc_attr_e( 'Conversations', 'wp-live-chat' ); ?>">
					<div class="wi-list-head">
						<label class="screen-reader-text" for="wi-search"><?php esc_html_e( 'Search conversations', 'wp-live-chat' ); ?></label>
						<input type="search" id="wi-search" class="wi-search" placeholder="<?php esc_attr_e( 'Search name, email or phone', 'wp-live-chat' ); ?>" autocomplete="off">
						<div class="wi-filters" role="group" aria-label="<?php esc_attr_e( 'Chat status', 'wp-live-chat' ); ?>">
							<button type="button" class="wi-filter is-active" data-status="all"><?php esc_html_e( 'All', 'wp-live-chat' ); ?></button>
							<button type="button" class="wi-filter" data-status="open"><?php esc_html_e( 'Open', 'wp-live-chat' ); ?></button>
							<button type="button" class="wi-filter" data-status="closed"><?php esc_html_e( 'Closed', 'wp-live-chat' ); ?></button>
						</div>
					</div>

					<div class="wi-threads" id="wi-threads"></div>
					<p class="wi-list-empty" id="wi-thread-empty"><?php esc_html_e( 'No conversations yet.', 'wp-live-chat' ); ?></p>
				</aside>

				<section class="wi-chat-pane" aria-label="<?php esc_attr_e( 'Conversation', 'wp-live-chat' ); ?>">
					<div class="wi-empty" id="wi-chat-empty">
						<span class="wi-empty-mark" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="26" height="26"><path d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2H9l-5 4V7a2 2 0 012-2z" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
						</span>
						<h2><?php esc_html_e( 'No chat selected', 'wp-live-chat' ); ?></h2>
						<p><?php echo esc_html( '' !== $options['intro'] ? $options['intro'] : __( 'Pick a conversation on the left to start replying. Replies go straight to the visitor.', 'wp-live-chat' ) ); ?></p>
					</div>

					<div class="wi-chat" id="wi-chat" hidden>
						<header class="wi-chat-head">
							<button type="button" class="wi-back" id="wi-back" aria-label="<?php esc_attr_e( 'Back to the list', 'wp-live-chat' ); ?>">
								<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
							<div class="wi-chat-who">
								<strong id="wi-name"></strong>
								<span id="wi-meta"></span>
							</div>
							<span class="wi-rating" id="wi-rating"></span>
							<button type="button" class="wi-btn wi-btn-quiet" id="wi-status" disabled></button>
						</header>

						<?php if ( $options['show_leads'] ) : ?>
							<div class="wi-stage-bar">
								<label for="wi-lead"><?php esc_html_e( 'Lead stage', 'wp-live-chat' ); ?></label>
								<select id="wi-lead" disabled>
									<?php foreach ( $stages as $stage_key => $stage_label ) : ?>
										<option value="<?php echo esc_attr( $stage_key ); ?>"><?php echo esc_html( $stage_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						<?php endif; ?>

						<div class="wi-messages" id="wi-messages" role="log" aria-live="polite"></div>

						<p class="wi-typing" id="wi-typing" hidden></p>

						<form class="wi-reply" id="wi-form">
							<label class="screen-reader-text" for="wi-input"><?php esc_html_e( 'Reply', 'wp-live-chat' ); ?></label>
							<div class="wi-quick" id="wi-quick" hidden></div>
							<div class="wi-composer">
								<textarea id="wi-input" rows="1" maxlength="2000" placeholder="<?php esc_attr_e( 'Write a reply…', 'wp-live-chat' ); ?>"></textarea>
								<button type="submit" class="wi-send" id="wi-send" aria-label="<?php esc_attr_e( 'Send reply', 'wp-live-chat' ); ?>">
									<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 12l16-8-6 8 6 8z" fill="currentColor"/></svg>
								</button>
							</div>
						</form>
					</div>
				</section>
			</main>
		</div>
		<?php
		self::foot();
	}

	/**
	 * Quick replies for the composer.
	 *
	 * @param array $settings Plugin settings.
	 * @return array
	 */
	private static function quick_replies( $settings ) {
		$raw   = isset( $settings['quick_replies'] ) ? (string) $settings['quick_replies'] : '';
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$lines = array_values( array_filter( array_map( 'trim', (array) $lines ), 'strlen' ) );

		return array_slice( $lines, 0, 30 );
	}
}
