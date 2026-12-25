<?php
/**
 * Admin screens: settings, usage, leads, chat history.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * The "Codevyne AI Chat" admin menu.
 */
final class Admin {

	private const GROUP = 'codevynewp_ai_settings_group';

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'settings' ) );
		add_action( 'admin_post_codevynewp_ai_test', array( $this, 'test_connection' ) );
		add_action( 'admin_post_codevynewp_ai_export', array( $this, 'export' ) );
		add_action( 'admin_post_codevynewp_ai_clear_error', array( $this, 'clear_error' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CODEVYNEWP_AI_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Menu pages.
	 */
	public function menu(): void {
		add_menu_page(
			__( 'Codevyne AI Chat Assistant', 'codevyne-ai-chat-assistant' ),
			__( 'Codevyne AI Chat', 'codevyne-ai-chat-assistant' ),
			'manage_options',
			'codevynewp-ai-settings',
			array( $this, 'settings_page' ),
			'dashicons-format-chat',
			58
		);
		add_submenu_page( 'codevynewp-ai-settings', __( 'Settings', 'codevyne-ai-chat-assistant' ), __( 'Settings', 'codevyne-ai-chat-assistant' ), 'manage_options', 'codevynewp-ai-settings', array( $this, 'settings_page' ) );
		$hook = add_submenu_page( 'codevynewp-ai-settings', __( 'Leads', 'codevyne-ai-chat-assistant' ), __( 'Leads', 'codevyne-ai-chat-assistant' ), 'manage_options', 'codevynewp-ai-leads', array( $this, 'leads_page' ) );
		add_action( 'load-' . $hook, array( $this, 'leads_actions' ) );
		$hook = add_submenu_page( 'codevynewp-ai-settings', __( 'Chat history', 'codevyne-ai-chat-assistant' ), __( 'Chat history', 'codevyne-ai-chat-assistant' ), 'manage_options', 'codevynewp-ai-chats', array( $this, 'chats_page' ) );
		add_action( 'load-' . $hook, array( $this, 'chats_actions' ) );
	}

	/**
	 * Admin styles on our pages.
	 *
	 * @param string $hook Page hook.
	 */
	public function assets( string $hook ): void {
		if ( str_contains( $hook, 'codevynewp-ai-' ) ) {
			wp_enqueue_style( 'codevynewp-ai-admin', CODEVYNEWP_AI_URL . 'assets/css/admin.css', array(), CODEVYNEWP_AI_VERSION );
			if ( str_contains( $hook, 'codevynewp-ai-settings' ) ) {
				wp_enqueue_media();
				wp_enqueue_style( 'wp-color-picker' );
				wp_enqueue_script( 'codevynewp-ai-admin', CODEVYNEWP_AI_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), CODEVYNEWP_AI_VERSION, true );
				wp_localize_script(
					'codevynewp-ai-admin',
					'codevynewpAiAdmin',
					array(
						'choose' => __( 'Choose an image', 'codevyne-ai-chat-assistant' ),
						'use'    => __( 'Use this image', 'codevyne-ai-chat-assistant' ),
					)
				);
			}
		}
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=codevynewp-ai-settings' ) ) . '">' . esc_html__( 'Settings', 'codevyne-ai-chat-assistant' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the option.
	 */
	public function settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Sanitises settings and saves the API key, which is kept in its own non-autoloaded option.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php checks the nonce before this runs.
		if ( isset( $_POST['option_page'] ) && self::GROUP === $_POST['option_page'] && current_user_can( 'manage_options' ) ) {
			foreach ( array_keys( Providers::classes() ) as $provider ) {
				$field  = Settings::key_option( $provider );
				$remove = 'anthropic' === $provider ? 'codevynewp_ai_remove_key' : 'codevynewp_ai_remove_' . $provider . '_key';
				if ( ! empty( $_POST[ $remove ] ) ) {
					delete_option( $field );
				} elseif ( isset( $_POST[ $field ] ) ) {
					$key = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
					if ( '' !== $key ) {
						Settings::save_provider_key( $provider, $key );
					}
				}
			}
		}
		// phpcs:enable
		return Settings::sanitize( $input );
	}

	/**
	 * Settings page.
	 */
	public function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = Settings::all();
		$name     = Settings::OPTION;
		$pages    = get_pages( array( 'post_status' => 'publish,draft,private' ) );
		$sections = array(
			'codevynewp-ai-sec-setup'     => __( 'Add to your site', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-api'       => __( 'AI services', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-business'  => __( 'Your business', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-sources'   => __( 'Knowledge sources', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-assistant' => __( 'Assistant', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-window'    => __( 'Chat window', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-appear'    => __( 'Where the chat appears', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-leads'     => __( 'Leads', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-history'   => __( 'Chat history', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-limits'    => __( 'Limits and privacy', 'codevyne-ai-chat-assistant' ),
			'codevynewp-ai-sec-usage'     => __( 'Usage', 'codevyne-ai-chat-assistant' ),
		);
		?>
		<div class="wrap codevynewp-ai-admin codevynewp-ai-settings">
			<?php $this->hero( $s ); ?>
			<hr class="wp-header-end">
			<?php $this->notices(); ?>
			<?php $this->status_cards( $s ); ?>

			<div class="codevynewp-ai-layout">
				<nav class="codevynewp-ai-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'codevyne-ai-chat-assistant' ); ?>">
					<ul>
						<?php foreach ( $sections as $id => $label ) : ?>
							<li><a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</nav>

				<div class="codevynewp-ai-content">
					<section class="codevynewp-ai-section" id="codevynewp-ai-sec-setup">
						<?php $this->section_head( 'dashicons-admin-site-alt3', $sections['codevynewp-ai-sec-setup'], __( 'Four ways to show the chat. You can use more than one.', 'codevyne-ai-chat-assistant' ) ); ?>
						<div class="codevynewp-ai-section__body">
							<div class="codevynewp-ai-ways">
								<div class="codevynewp-ai-way">
									<span class="codevynewp-ai-way__num">1</span>
									<div>
										<strong><?php esc_html_e( 'Shortcode in any page or post', 'codevyne-ai-chat-assistant' ); ?></strong>
										<p><code class="codevynewp-ai-copy" tabindex="0" title="<?php esc_attr_e( 'Click to copy', 'codevyne-ai-chat-assistant' ); ?>">[codevyne_ai_chat]</code></p>
									</div>
								</div>
								<div class="codevynewp-ai-way">
									<span class="codevynewp-ai-way__num">2</span>
									<div>
										<strong><?php esc_html_e( 'Block in the editor', 'codevyne-ai-chat-assistant' ); ?></strong>
										<p>
											<?php
											printf(
												/* translators: %s: block name */
												esc_html__( 'Add the %s block where you want the chat.', 'codevyne-ai-chat-assistant' ),
												'<strong>' . esc_html__( 'AI Chat', 'codevyne-ai-chat-assistant' ) . '</strong>'
											);
											?>
										</p>
									</div>
								</div>
								<div class="codevynewp-ai-way">
									<span class="codevynewp-ai-way__num">3</span>
									<div>
										<strong><?php esc_html_e( 'Full-screen chat page', 'codevyne-ai-chat-assistant' ); ?></strong>
										<p>
											<?php
											printf(
												/* translators: %s: template name */
												esc_html__( 'Edit a page, open Page Attributes and pick the template %s.', 'codevyne-ai-chat-assistant' ),
												'<strong>' . esc_html__( 'AI chat (full page)', 'codevyne-ai-chat-assistant' ) . '</strong>'
											);
											?>
										</p>
									</div>
								</div>
								<div class="codevynewp-ai-way">
									<span class="codevynewp-ai-way__num">4</span>
									<div>
										<strong><?php esc_html_e( 'Chat popup on every page', 'codevyne-ai-chat-assistant' ); ?></strong>
										<p><?php esc_html_e( 'Turn on the chat popup below. Any link to #codevynewp-ai-open also opens it.', 'codevyne-ai-chat-assistant' ); ?></p>
									</div>
								</div>
							</div>
							<p class="codevynewp-ai-privacy-note"><span class="dashicons dashicons-privacy" aria-hidden="true"></span> <?php esc_html_e( 'Nothing is sent to an AI service until you save an API key. After that, each visitor question, with the matching parts of your site content, is sent to the first AI service in your order (Anthropic, OpenAI or Google) to write the answer, and to the next one only if that one fails.', 'codevyne-ai-chat-assistant' ); ?></p>
						</div>
					</section>

					<form method="post" action="options.php" class="codevynewp-ai-form" id="codevynewp-ai-settings-form">
						<?php settings_fields( self::GROUP ); ?>

						<?php $this->api_section( $s, $sections['codevynewp-ai-sec-api'] ); ?>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-business">
							<?php $this->section_head( 'dashicons-store', $sections['codevynewp-ai-sec-business'], __( 'The assistant uses these details to answer questions about you. Write them in plain words.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->text_row( 'business_name', __( 'Business name', 'codevyne-ai-chat-assistant' ), $s, __( 'Leave empty to use the site title.', 'codevyne-ai-chat-assistant' ) );
								$this->textarea_row( 'business_about', __( 'What the business does', 'codevyne-ai-chat-assistant' ), $s, __( 'A few sentences: what you sell or offer, where, and for whom. Example: "We are a bicycle shop in Pune. We sell and repair city bikes and e-bikes."', 'codevyne-ai-chat-assistant' ), 4 );
								$this->textarea_row( 'business_topics', __( 'Topics the assistant may talk about', 'codevyne-ai-chat-assistant' ), $s, __( 'Optional. The assistant politely declines questions outside your business and these topics.', 'codevyne-ai-chat-assistant' ), 3 );
								$this->textarea_row( 'knowledge', __( 'Facts and FAQ', 'codevyne-ai-chat-assistant' ), $s, __( 'Opening hours, prices, delivery areas, policies, common questions and answers. The assistant treats this as true and is told not to guess anything that is missing. Up to 30,000 characters.', 'codevyne-ai-chat-assistant' ), 10 );
								$this->page_row( 'contact_page_id', __( 'Contact page', 'codevyne-ai-chat-assistant' ), $s, $pages, __( 'Optional. The assistant links to it when a visitor needs a person.', 'codevyne-ai-chat-assistant' ) );
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-sources">
							<?php $this->section_head( 'dashicons-search', $sections['codevynewp-ai-sec-sources'], __( 'Which parts of your site the assistant may search and link to.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><?php esc_html_e( 'Search these on your site', 'codevyne-ai-chat-assistant' ); ?></th>
									<td>
										<fieldset class="codevynewp-ai-chips">
											<legend class="screen-reader-text"><?php esc_html_e( 'Search these on your site', 'codevyne-ai-chat-assistant' ); ?></legend>
											<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) : ?>
												<?php
												if ( in_array( $type->name, array( 'attachment', 'product' ), true ) ) {
													continue;
												}
												?>
												<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[search_post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['search_post_types'], true ) ); ?>> <span><?php echo esc_html( $type->labels->name ); ?></span></label>
											<?php endforeach; ?>
										</fieldset>
										<p class="description"><?php esc_html_e( 'The assistant searches published, public content of these types and links to it in answers. Password-protected and private content is never used.', 'codevyne-ai-chat-assistant' ); ?></p>
									</td>
								</tr>
								<?php
								if ( Products::available() ) {
									$this->checkbox_row( 'search_products', __( 'WooCommerce products', 'codevyne-ai-chat-assistant' ), $s, __( 'Let the assistant search your products and show product cards with price and stock.', 'codevyne-ai-chat-assistant' ) );
								} else {
									printf( '<input type="hidden" name="%1$s[search_products]" value="%2$d">', esc_attr( $name ), ! empty( $s['search_products'] ) ? 1 : 0 );
								}
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-assistant">
							<?php $this->section_head( 'dashicons-admin-users', $sections['codevynewp-ai-sec-assistant'], __( 'Its name, tone, language and how long its answers are.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->text_row( 'assistant_name', __( 'Assistant name', 'codevyne-ai-chat-assistant' ), $s );
								$this->select_row( 'tone', __( 'Tone', 'codevyne-ai-chat-assistant' ), $s, Settings::tones() );
								?>
								<tr>
									<th scope="row"><label for="codevynewp_ai_language"><?php esc_html_e( 'Language', 'codevyne-ai-chat-assistant' ); ?></label></th>
									<td>
										<div class="codevynewp-ai-inline-fields">
											<select id="codevynewp_ai_language" name="<?php echo esc_attr( $name ); ?>[language]">
												<?php foreach ( Settings::languages() as $value => $label ) : ?>
													<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['language'], $value ); ?>><?php echo esc_html( $label ); ?></option>
												<?php endforeach; ?>
											</select>
											<input type="text" name="<?php echo esc_attr( $name ); ?>[custom_language]" value="<?php echo esc_attr( $s['custom_language'] ); ?>" class="regular-text" aria-label="<?php esc_attr_e( 'Language name', 'codevyne-ai-chat-assistant' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Spanish', 'codevyne-ai-chat-assistant' ); ?>">
										</div>
									</td>
								</tr>
								<?php
								$this->select_row( 'answer_length', __( 'Answer length', 'codevyne-ai-chat-assistant' ), $s, Settings::lengths() );
								$this->textarea_row( 'extra_instructions', __( 'Extra instructions', 'codevyne-ai-chat-assistant' ), $s, __( 'Optional, in plain words. Example: "Mention free delivery over $50 when people ask about shipping." These cannot switch off the built-in safety rules.', 'codevyne-ai-chat-assistant' ), 4 );
								$this->number_row( 'max_turns', __( 'Questions per chat', 'codevyne-ai-chat-assistant' ), $s, __( 'After this many questions, the visitor is asked to start a new chat. Long chats cost more.', 'codevyne-ai-chat-assistant' ) );
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-window">
							<?php $this->section_head( 'dashicons-format-chat', $sections['codevynewp-ai-sec-window'], __( 'How the chat looks and what it says first.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->image_row( 'avatar_image_id', __( 'Assistant picture', 'codevyne-ai-chat-assistant' ), $s, __( 'Shown as a circle in the chat header and beside each answer. Use a square image, at least 150 x 150 pixels. Without one, the chat uses your Site Icon, or the first letters of the assistant name.', 'codevyne-ai-chat-assistant' ) );
								$this->textarea_row( 'greeting', __( 'Greeting', 'codevyne-ai-chat-assistant' ), $s, __( '{greeting} becomes Good morning, Good afternoon or Good evening. {assistant} is the assistant name, {business} the business name.', 'codevyne-ai-chat-assistant' ), 3 );
								$this->textarea_row( 'suggestions', __( 'Suggested questions', 'codevyne-ai-chat-assistant' ), $s, __( 'One per line, up to 6. Shown as buttons before the first message.', 'codevyne-ai-chat-assistant' ), 4 );
								$this->text_row( 'app_headline', __( 'Welcome headline', 'codevyne-ai-chat-assistant' ), $s, __( 'The big line on the full-screen chat page before the first question. The last two words are shown in colour.', 'codevyne-ai-chat-assistant' ) );
								$this->textarea_row( 'disclaimer', __( 'Disclaimer', 'codevyne-ai-chat-assistant' ), $s, __( 'Optional small print under the chat box, for example "Answers are AI generated and may contain mistakes." Leave empty to show nothing.', 'codevyne-ai-chat-assistant' ), 2 );
								$this->color_row( 'brand_color', __( 'Brand colour', 'codevyne-ai-chat-assistant' ), $s );
								$this->color_row( 'accent_color', __( 'Accent colour', 'codevyne-ai-chat-assistant' ), $s );
								$this->select_row(
									'theme',
									__( 'Theme', 'codevyne-ai-chat-assistant' ),
									$s,
									array(
										'light' => __( 'Light', 'codevyne-ai-chat-assistant' ),
										'dark'  => __( 'Dark', 'codevyne-ai-chat-assistant' ),
										'auto'  => __( "Auto (follows the visitor's device)", 'codevyne-ai-chat-assistant' ),
									),
									__( 'The shortcode and the block can override it per page.', 'codevyne-ai-chat-assistant' )
								);
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-appear">
							<?php $this->section_head( 'dashicons-testimonial', $sections['codevynewp-ai-sec-appear'], __( 'The chat page, the popup icon on every page and the WhatsApp buttons.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->page_row( 'chat_page_id', __( 'Chat page', 'codevyne-ai-chat-assistant' ), $s, $pages, __( 'The page that shows the chat, for example a page with the [codevyne_ai_chat] shortcode. Used by the "Ask AI" button.', 'codevyne-ai-chat-assistant' ) );
								$this->checkbox_row( 'chat_page_fullscreen', __( 'Full-screen chat page', 'codevyne-ai-chat-assistant' ), $s, __( 'Show the chat page as a full-screen chat app without the theme header and footer, with a sidebar for New chat and the visitor\'s recent chats (kept in their own browser).', 'codevyne-ai-chat-assistant' ) );
								$this->checkbox_row( 'chat_popup', __( 'Chat popup', 'codevyne-ai-chat-assistant' ), $s, __( 'Show a chat icon on every page that opens the chat in a popup. The chat page and pages that already show the chat skip it.', 'codevyne-ai-chat-assistant' ) );
								$this->checkbox_row( 'floating_launcher', __( 'Floating "Ask AI" button', 'codevyne-ai-chat-assistant' ), $s, __( 'Show an "Ask AI" button on every page that opens the chat page. Not shown while the chat popup is on.', 'codevyne-ai-chat-assistant' ) );
								?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Icon position', 'codevyne-ai-chat-assistant' ); ?></th>
									<td>
										<fieldset class="codevynewp-ai-segmented">
											<legend class="screen-reader-text"><?php esc_html_e( 'Icon position', 'codevyne-ai-chat-assistant' ); ?></legend>
											<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[floating_position]" value="left" <?php checked( $s['floating_position'], 'left' ); ?>> <span><?php esc_html_e( 'Bottom left', 'codevyne-ai-chat-assistant' ); ?></span></label>
											<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[floating_position]" value="right" <?php checked( $s['floating_position'], 'right' ); ?>> <span><?php esc_html_e( 'Bottom right', 'codevyne-ai-chat-assistant' ); ?></span></label>
										</fieldset>
										<p class="description"><?php esc_html_e( 'Also moves the floating WhatsApp button to the same side.', 'codevyne-ai-chat-assistant' ); ?></p>
									</td>
								</tr>
								<?php
								$this->image_row( 'launcher_image_id', __( 'Icon image', 'codevyne-ai-chat-assistant' ), $s, __( 'Replaces the chat bubble in the popup icon. Use a square image of at least 150 x 150 pixels.', 'codevyne-ai-chat-assistant' ) );
								$this->text_row( 'popup_label', __( 'Icon text', 'codevyne-ai-chat-assistant' ), $s, __( 'Optional, up to 30 characters, e.g. "Ask us". Any link to #codevynewp-ai-open on your site also opens the popup.', 'codevyne-ai-chat-assistant' ) );
								$this->text_row( 'whatsapp_number', __( 'WhatsApp number', 'codevyne-ai-chat-assistant' ), $s, __( 'Optional. With country code, digits only, e.g. 14155550123. Leave empty to hide the WhatsApp buttons.', 'codevyne-ai-chat-assistant' ) );
								$this->text_row( 'whatsapp_message', __( 'WhatsApp starting message', 'codevyne-ai-chat-assistant' ), $s );
								$this->checkbox_row( 'floating_whatsapp', __( 'Floating WhatsApp button', 'codevyne-ai-chat-assistant' ), $s, __( 'Show a WhatsApp button at the bottom of every page.', 'codevyne-ai-chat-assistant' ) );
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-leads">
							<?php $this->section_head( 'dashicons-groups', $sections['codevynewp-ai-sec-leads'], __( 'Contact requests that visitors leave in the chat.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->checkbox_row( 'lead_capture', __( 'Collect contact requests', 'codevyne-ai-chat-assistant' ), $s, __( 'Lets visitors leave their name and contact details in the chat, with their consent.', 'codevyne-ai-chat-assistant' ) );
								$this->select_row( 'lead_contact', __( 'Ask for', 'codevyne-ai-chat-assistant' ), $s, Settings::lead_contacts() );
								$this->checkbox_row( 'lead_ask_city', __( 'City', 'codevyne-ai-chat-assistant' ), $s, __( 'Also ask for the visitor\'s city (optional field).', 'codevyne-ai-chat-assistant' ) );
								$this->text_row( 'consent_text', __( 'Consent text', 'codevyne-ai-chat-assistant' ), $s, __( 'Shown beside the consent tick box. Leave empty for the default text.', 'codevyne-ai-chat-assistant' ) );
								$this->text_row( 'lead_notify_email', __( 'Email new leads to', 'codevyne-ai-chat-assistant' ), $s, __( 'Leave empty to use the site admin email.', 'codevyne-ai-chat-assistant' ) );
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-history">
							<?php $this->section_head( 'dashicons-backup', $sections['codevynewp-ai-sec-history'], __( 'Read what visitors asked and what the assistant answered.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->checkbox_row( 'log_chats', __( 'Keep chat history', 'codevyne-ai-chat-assistant' ), $s, __( 'Save questions and answers so you can read them under Codevyne AI Chat > Chat history. Off by default. If you turn it on, mention it in your privacy policy.', 'codevyne-ai-chat-assistant' ) );
								$this->number_row( 'log_days', __( 'Delete chats after (days)', 'codevyne-ai-chat-assistant' ), $s, __( 'Older chats are deleted automatically once a day. 1 to 365.', 'codevyne-ai-chat-assistant' ) );
								?>
							</table>
						</section>

						<section class="codevynewp-ai-section" id="codevynewp-ai-sec-limits">
							<?php $this->section_head( 'dashicons-shield', $sections['codevynewp-ai-sec-limits'], __( 'Caps that keep your Anthropic bill and misuse in check.', 'codevyne-ai-chat-assistant' ) ); ?>
							<table class="form-table" role="presentation">
								<?php
								$this->number_row( 'limit_ip_hour', __( 'Messages per visitor per hour', 'codevyne-ai-chat-assistant' ), $s );
								$this->number_row( 'limit_ip_day', __( 'Messages per visitor per day', 'codevyne-ai-chat-assistant' ), $s );
								$this->number_row( 'limit_global_day', __( 'Messages per day, whole site', 'codevyne-ai-chat-assistant' ), $s, __( 'A spending cap: after this many messages in a day, the chat pauses until tomorrow.', 'codevyne-ai-chat-assistant' ) );
								$this->select_row(
									'trust_proxy_header',
									__( 'Visitor IP header', 'codevyne-ai-chat-assistant' ),
									$s,
									array(
										''               => __( 'REMOTE_ADDR (default)', 'codevyne-ai-chat-assistant' ),
										'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP (Cloudflare)',
										'HTTP_X_FORWARDED_FOR' => 'X-Forwarded-For',
										'HTTP_X_REAL_IP' => 'X-Real-IP',
									),
									__( 'Change only if the site sits behind Cloudflare or another proxy; otherwise all visitors share one limit.', 'codevyne-ai-chat-assistant' )
								);
								$this->checkbox_row( 'delete_data_on_uninstall', __( 'Delete data on uninstall', 'codevyne-ai-chat-assistant' ), $s, __( 'Removes settings, the API key, usage, leads and chat history when the plugin is deleted.', 'codevyne-ai-chat-assistant' ) );
								?>
							</table>
						</section>

						<div class="codevynewp-ai-savebar">
							<span class="codevynewp-ai-savebar__text" data-saved="<?php esc_attr_e( 'Changes apply to the chat as soon as you save.', 'codevyne-ai-chat-assistant' ); ?>" data-dirty="<?php esc_attr_e( 'You have unsaved changes.', 'codevyne-ai-chat-assistant' ); ?>"><?php esc_html_e( 'Changes apply to the chat as soon as you save.', 'codevyne-ai-chat-assistant' ); ?></span>
							<?php submit_button( __( 'Save changes', 'codevyne-ai-chat-assistant' ), 'primary large', 'submit', false ); ?>
						</div>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="codevynewp-ai-test-form" class="codevynewp-ai-hidden-form">
						<input type="hidden" name="action" value="codevynewp_ai_test">
						<?php wp_nonce_field( 'codevynewp_ai_test' ); ?>
					</form>

					<section class="codevynewp-ai-section" id="codevynewp-ai-sec-usage">
						<?php $this->section_head( 'dashicons-chart-bar', __( 'Usage (last 14 days)', 'codevyne-ai-chat-assistant' ), __( 'Estimated from list prices. Your Anthropic Console shows the exact bill.', 'codevyne-ai-chat-assistant' ) ); ?>
						<div class="codevynewp-ai-section__body">
							<?php $this->usage_box(); ?>
						</div>
					</section>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The AI services card: order, switching, effort, and a key and model for each service.
	 *
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $title Section title.
	 */
	private function api_section( array $s, string $title ): void {
		$name    = Settings::OPTION;
		$classes = Providers::classes();
		$links   = array(
			'anthropic' => 'https://console.anthropic.com/settings/keys',
			'openai'    => 'https://platform.openai.com/api-keys',
			'gemini'    => 'https://aistudio.google.com/apikey',
		);
		$hints   = array(
			'anthropic' => 'sk-ant-...',
			'openai'    => 'sk-...',
			'gemini'    => 'AIza...',
		);
		?>
		<section class="codevynewp-ai-section" id="codevynewp-ai-sec-api">
			<?php $this->section_head( 'dashicons-admin-network', $title, __( 'Add a key for one or more AI services. If the first one fails, the chat switches to the next one by itself.', 'codevyne-ai-chat-assistant' ) ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Order', 'codevyne-ai-chat-assistant' ); ?></th>
					<td>
						<ol class="codevynewp-ai-order" id="codevynewp-ai-order">
							<?php foreach ( Providers::order() as $id ) : ?>
								<?php
								$class = $classes[ $id ];
								$has   = '' !== Settings::provider_key( $id );
								?>
								<li class="codevynewp-ai-order__item" data-provider="<?php echo esc_attr( $id ); ?>">
									<input type="hidden" name="<?php echo esc_attr( $name ); ?>[provider_order][]" value="<?php echo esc_attr( $id ); ?>">
									<span class="codevynewp-ai-order__num" aria-hidden="true"></span>
									<span class="codevynewp-ai-order__name"><strong><?php echo esc_html( $class::name() ); ?></strong> <span class="codevynewp-ai-order__company"><?php echo esc_html( $class::company() ); ?></span></span>
									<span class="codevynewp-ai-badge codevynewp-ai-badge--<?php echo $has ? 'good' : 'off'; ?>"><?php echo $has ? esc_html__( 'Key saved', 'codevyne-ai-chat-assistant' ) : esc_html__( 'No key', 'codevyne-ai-chat-assistant' ); ?></span>
									<span class="codevynewp-ai-order__moves">
										<button type="button" class="button button-small codevynewp-ai-order__up" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: service name */ __( 'Move %s up', 'codevyne-ai-chat-assistant' ), $class::name() ) ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
										<button type="button" class="button button-small codevynewp-ai-order__down" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: service name */ __( 'Move %s down', 'codevyne-ai-chat-assistant' ), $class::name() ) ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
									</span>
								</li>
							<?php endforeach; ?>
						</ol>
						<p class="description"><?php esc_html_e( 'The chat uses the first service that has a key. Services without a key are skipped.', 'codevyne-ai-chat-assistant' ); ?></p>
					</td>
				</tr>
				<?php
				$this->checkbox_row( 'failover', __( 'Automatic switching', 'codevyne-ai-chat-assistant' ), $s, __( 'If a service fails (an error, a time-out, too many requests or no credit left), answer with the next one in the order.', 'codevyne-ai-chat-assistant' ) );
				$this->select_row( 'effort', __( 'Thinking effort', 'codevyne-ai-chat-assistant' ), $s, self::efforts(), __( 'Used by all three services.', 'codevyne-ai-chat-assistant' ) );
				?>
			</table>

			<?php foreach ( Providers::order() as $id ) : ?>
				<?php
				$class    = $classes[ $id ];
				$prefix   = $class::setting_prefix();
				$key      = Settings::provider_key( $id );
				$field    = Settings::key_option( $id );
				$remove   = 'anthropic' === $id ? 'codevynewp_ai_remove_key' : 'codevynewp_ai_remove_' . $id . '_key';
				$selected = (string) $s[ $prefix . 'model' ];
				?>
				<div class="codevynewp-ai-provider" id="codevynewp-ai-provider-<?php echo esc_attr( $id ); ?>">
					<h3 class="codevynewp-ai-provider__title"><?php echo esc_html( sprintf( '%1$s (%2$s)', $class::name(), $class::company() ) ); ?></h3>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( sprintf( /* translators: %s: company name */ __( '%s API key', 'codevyne-ai-chat-assistant' ), $class::company() ) ); ?></label></th>
							<td>
								<?php if ( Settings::provider_key_from_constant( $id ) ) : ?>
									<p><?php echo esc_html( sprintf( /* translators: %s: constant name */ __( 'Set in wp-config.php with %s.', 'codevyne-ai-chat-assistant' ), Settings::key_constant( $id ) ) ); ?></p>
								<?php else : ?>
									<input type="password" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" class="regular-text" autocomplete="new-password" value="" placeholder="<?php echo $key ? esc_attr( self::mask( $key ) ) : esc_attr( $hints[ $id ] ); ?>">
									<p class="description">
										<?php
										printf(
											/* translators: 1: link to the provider's key page, 2: constant name */
											esc_html__( 'Create a key on %1$s. Leave this field empty to keep the saved key. The key stays on your server and is never sent to the browser. You can also define %2$s in wp-config.php.', 'codevyne-ai-chat-assistant' ),
											'<a href="' . esc_url( $links[ $id ] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) wp_parse_url( $links[ $id ], PHP_URL_HOST ) ) . '</a>',
											'<code>' . esc_html( Settings::key_constant( $id ) ) . '</code>'
										);
										?>
									</p>
									<?php if ( $key ) : ?>
										<label class="codevynewp-ai-inline-check"><input type="checkbox" name="<?php echo esc_attr( $remove ); ?>" value="1"> <?php esc_html_e( 'Remove the saved key', 'codevyne-ai-chat-assistant' ); ?></label>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="codevynewp_ai_<?php echo esc_attr( $prefix ); ?>model"><?php esc_html_e( 'Model', 'codevyne-ai-chat-assistant' ); ?></label></th>
							<td>
								<select id="codevynewp_ai_<?php echo esc_attr( $prefix ); ?>model" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $prefix ); ?>model]">
									<?php foreach ( $class::models() as $model_id => $model ) : ?>
										<option value="<?php echo esc_attr( $model_id ); ?>" <?php selected( $selected, $model_id ); ?>><?php echo esc_html( $model['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php if ( 'anthropic' === $id ) : ?>
									<p class="description"><?php esc_html_e( 'Costs are rough estimates for short chats with a few searches. Watch the usage table after switching.', 'codevyne-ai-chat-assistant' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
						<?php $this->text_row( $prefix . 'custom_model', __( 'Custom model ID (optional)', 'codevyne-ai-chat-assistant' ), $s, __( 'Overrides the model above, for a newer model. Leave empty normally. Usage costs are not estimated for custom models.', 'codevyne-ai-chat-assistant' ) ); ?>
					</table>
				</div>
			<?php endforeach; ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Connection test', 'codevyne-ai-chat-assistant' ); ?></th>
					<td>
						<button type="submit" form="codevynewp-ai-test-form" class="button" id="codevynewp-ai-test-btn"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Test connection', 'codevyne-ai-chat-assistant' ); ?></button>
						<p class="description"><?php esc_html_e( 'Sends one short message to each service that has a key, with its saved model. It costs a fraction of a cent. Save your changes first.', 'codevyne-ai-chat-assistant' ); ?></p>
					</td>
				</tr>
			</table>
		</section>
		<?php
	}

	/**
	 * Thinking effort choices.
	 *
	 * @return array<string, string>
	 */
	private static function efforts(): array {
		return array(
			'low'    => __( 'Low: fast and cheap (recommended)', 'codevyne-ai-chat-assistant' ),
			'medium' => __( 'Medium', 'codevyne-ai-chat-assistant' ),
			'high'   => __( 'High: slower, costs more', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * Coloured header with the plugin name and quick links.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	private function hero( array $s ): void {
		$page = ! empty( $s['chat_page_id'] ) && 'publish' === get_post_status( (int) $s['chat_page_id'] ) ? get_permalink( (int) $s['chat_page_id'] ) : '';
		$logo = Settings::image_url( 'avatar_image_id' );
		if ( '' === $logo ) {
			$logo = (string) get_site_icon_url( 96 );
		}
		?>
		<div class="codevynewp-ai-hero">
			<div class="codevynewp-ai-hero__brand">
				<span class="codevynewp-ai-hero__logo">
					<?php if ( $logo ) : ?>
						<img src="<?php echo esc_url( $logo ); ?>" alt="">
					<?php else : ?>
						<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
					<?php endif; ?>
				</span>
				<div>
					<h1><?php esc_html_e( 'Codevyne AI Chat Assistant', 'codevyne-ai-chat-assistant' ); ?> <span class="codevynewp-ai-hero__version">v<?php echo esc_html( CODEVYNEWP_AI_VERSION ); ?></span></h1>
					<p><?php echo esc_html( sprintf( /* translators: %s: business or site name */ __( 'An AI chat for %s that answers from your own content and facts.', 'codevyne-ai-chat-assistant' ), Settings::business_name() ) ); ?></p>
				</div>
			</div>
			<div class="codevynewp-ai-hero__links">
				<?php if ( $page ) : ?>
					<a class="codevynewp-ai-hero__btn codevynewp-ai-hero__btn--light" href="<?php echo esc_url( $page ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span> <?php esc_html_e( 'Open chat page', 'codevyne-ai-chat-assistant' ); ?></a>
				<?php endif; ?>
				<a class="codevynewp-ai-hero__btn" href="<?php echo esc_url( admin_url( 'admin.php?page=codevynewp-ai-leads' ) ); ?>"><span class="dashicons dashicons-groups" aria-hidden="true"></span> <?php esc_html_e( 'Leads', 'codevyne-ai-chat-assistant' ); ?></a>
				<a class="codevynewp-ai-hero__btn" href="<?php echo esc_url( admin_url( 'admin.php?page=codevynewp-ai-chats' ) ); ?>"><span class="dashicons dashicons-backup" aria-hidden="true"></span> <?php esc_html_e( 'Chat history', 'codevyne-ai-chat-assistant' ); ?></a>
			</div>
		</div>
		<?php
	}

	/**
	 * Row of small cards with the state of the plugin.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	private function status_cards( array $s ): void {
		$classes = Providers::classes();
		$ready   = Providers::ready();
		$names   = array_map( static fn( string $id ): string => $classes[ $id ]::name(), $ready );
		$first   = $ready[0] ?? 'anthropic';
		$model   = $classes[ $first ]::model_label();
		$effort  = self::efforts()[ $s['effort'] ] ?? (string) $s['effort'];
		$today   = Usage::all()[ wp_date( 'Y-m-d' ) ] ?? array();
		$error   = get_option( 'codevynewp_ai_last_error' );
		$failed  = is_array( $error ) && time() - (int) $error['time'] < DAY_IN_SECONDS;
		$cards   = array(
			array(
				'icon'  => 'dashicons-admin-network',
				'label' => __( 'AI services', 'codevyne-ai-chat-assistant' ),
				'value' => ! $ready ? __( 'Not added', 'codevyne-ai-chat-assistant' ) : ( $failed ? __( 'Last chat failed', 'codevyne-ai-chat-assistant' ) : sprintf( /* translators: %d: number of services */ _n( '%d connected', '%d connected', count( $ready ), 'codevyne-ai-chat-assistant' ), count( $ready ) ) ),
				'note'  => ! $ready ? __( 'Add a key under AI services.', 'codevyne-ai-chat-assistant' ) : implode( ' → ', $names ),
				'tone'  => ! $ready ? 'bad' : ( $failed ? 'warn' : 'good' ),
			),
			array(
				'icon'  => 'dashicons-superhero-alt',
				'label' => __( 'Model', 'codevyne-ai-chat-assistant' ),
				'value' => $model,
				'note'  => sprintf( /* translators: %s: effort */ __( 'Effort: %s', 'codevyne-ai-chat-assistant' ), (string) strtok( $effort, ':' ) ),
				'tone'  => '',
			),
			array(
				'icon'  => 'dashicons-chart-area',
				'label' => __( 'Today', 'codevyne-ai-chat-assistant' ),
				'value' => sprintf( /* translators: %s: number */ _n( '%s message', '%s messages', (int) ( $today['messages'] ?? 0 ), 'codevyne-ai-chat-assistant' ), number_format_i18n( (float) ( $today['messages'] ?? 0 ) ) ),
				'note'  => sprintf( /* translators: %1$s: cost, %2$s: daily cap */ __( 'About US$%1$s · cap %2$s a day', 'codevyne-ai-chat-assistant' ), number_format_i18n( (float) ( $today['cost_usd'] ?? 0 ), 2 ), number_format_i18n( (float) $s['limit_global_day'] ) ),
				'tone'  => '',
			),
			array(
				'icon'  => 'dashicons-testimonial',
				'label' => __( 'Chat popup', 'codevyne-ai-chat-assistant' ),
				'value' => ! empty( $s['chat_popup'] ) ? __( 'On', 'codevyne-ai-chat-assistant' ) : __( 'Off', 'codevyne-ai-chat-assistant' ),
				'note'  => ! empty( $s['chat_popup'] ) ? ( 'left' === $s['floating_position'] ? __( 'Bottom left of every page', 'codevyne-ai-chat-assistant' ) : __( 'Bottom right of every page', 'codevyne-ai-chat-assistant' ) ) : __( 'Turn on under Where the chat appears.', 'codevyne-ai-chat-assistant' ),
				'tone'  => ! empty( $s['chat_popup'] ) ? 'good' : 'off',
			),
			array(
				'icon'  => 'dashicons-backup',
				'label' => __( 'Chat history', 'codevyne-ai-chat-assistant' ),
				'value' => ! empty( $s['log_chats'] ) ? __( 'On', 'codevyne-ai-chat-assistant' ) : __( 'Off', 'codevyne-ai-chat-assistant' ),
				'note'  => ! empty( $s['log_chats'] ) ? sprintf( /* translators: %1$s: number of chats, %2$d: days */ __( '%1$s saved · kept %2$d days', 'codevyne-ai-chat-assistant' ), number_format_i18n( Chat_Log::count() ), (int) $s['log_days'] ) : __( 'Turn on under Chat history.', 'codevyne-ai-chat-assistant' ),
				'tone'  => ! empty( $s['log_chats'] ) ? 'good' : 'off',
			),
		);
		echo '<div class="codevynewp-ai-stats">';
		foreach ( $cards as $card ) {
			printf(
				'<div class="codevynewp-ai-stat%1$s"><span class="codevynewp-ai-stat__icon dashicons %2$s" aria-hidden="true"></span><div class="codevynewp-ai-stat__text"><span class="codevynewp-ai-stat__label">%3$s</span><strong class="codevynewp-ai-stat__value">%4$s</strong><span class="codevynewp-ai-stat__note">%5$s</span></div></div>',
				$card['tone'] ? ' codevynewp-ai-stat--' . esc_attr( $card['tone'] ) : '',
				esc_attr( $card['icon'] ),
				esc_html( $card['label'] ),
				esc_html( $card['value'] ),
				esc_html( $card['note'] )
			);
		}
		echo '</div>';
	}

	/**
	 * Heading of one settings card.
	 *
	 * @param string $icon  Dashicon class.
	 * @param string $title Title.
	 * @param string $desc  One line about the section.
	 */
	private function section_head( string $icon, string $title, string $desc ): void {
		printf(
			'<div class="codevynewp-ai-section__head"><span class="codevynewp-ai-section__icon dashicons %1$s" aria-hidden="true"></span><div><h2>%2$s</h2><p>%3$s</p></div></div>',
			esc_attr( $icon ),
			esc_html( $title ),
			esc_html( $desc )
		);
	}

	/**
	 * Admin notices for our pages.
	 */
	private function notices(): void {
		// Pages outside the Settings menu don't show "Settings saved." by themselves.
		settings_errors();
		$test = get_transient( 'codevynewp_ai_test_result_' . get_current_user_id() );
		if ( is_array( $test ) ) {
			delete_transient( 'codevynewp_ai_test_result_' . get_current_user_id() );
			printf(
				'<div class="notice notice-%1$s"><p>%2$s</p></div>',
				$test['ok'] ? 'success' : 'error',
				nl2br( esc_html( $test['message'] ) )
			);
		}
		if ( ! Settings::has_any_key() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Add an API key for Claude, ChatGPT or Gemini under AI services. Until then, the chat shows a "not set up yet" message.', 'codevyne-ai-chat-assistant' ) . '</p></div>';
		}
		$switch = get_option( Providers::SWITCH_OPTION );
		if ( is_array( $switch ) && time() - (int) $switch['time'] < DAY_IN_SECONDS ) {
			$classes = Providers::classes();
			$from    = isset( $classes[ $switch['from'] ] ) ? $classes[ $switch['from'] ]::name() : (string) $switch['from'];
			$to      = isset( $classes[ $switch['to'] ] ) ? $classes[ $switch['to'] ]::name() : (string) $switch['to'];
			printf(
				'<div class="notice notice-info codevynewp-ai-last-switch"><p>%1$s <code>%2$s</code></p></div>',
				esc_html( sprintf( /* translators: 1: time, 2: service that failed, 3: service that answered */ __( 'Switched service (%1$s): %2$s failed, so %3$s answered. Reason:', 'codevyne-ai-chat-assistant' ), wp_date( 'j M, g:i a', (int) $switch['time'] ), $from, $to ) ),
				esc_html( (string) $switch['message'] )
			);
		}
		$error = get_option( 'codevynewp_ai_last_error' );
		if ( is_array( $error ) && time() - (int) $error['time'] < DAY_IN_SECONDS ) {
			$clear = wp_nonce_url( admin_url( 'admin-post.php?action=codevynewp_ai_clear_error' ), 'codevynewp_ai_clear_error' );
			printf(
				'<div class="notice notice-info codevynewp-ai-last-error"><p>%1$s <code>%2$s</code></p><p><a class="button button-small" href="%3$s">%4$s</a> <span class="description">%5$s</span></p></div>',
				esc_html( sprintf( /* translators: %s: time */ __( 'Last chat error (%s):', 'codevyne-ai-chat-assistant' ), wp_date( 'j M, g:i a', (int) $error['time'] ) ) ),
				esc_html( (string) $error['message'] ),
				esc_url( $clear ),
				esc_html__( 'Clear this message', 'codevyne-ai-chat-assistant' ),
				esc_html__( 'It also clears by itself after the next chat that works.', 'codevyne-ai-chat-assistant' )
			);
		}
	}

	/**
	 * Usage for the last 14 days.
	 */
	private function usage_box(): void {
		$rows = array_slice( Usage::all(), 0, 14, true );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No chats yet.', 'codevyne-ai-chat-assistant' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped codevynewp-ai-usage"><thead><tr>';
		foreach ( array( __( 'Date', 'codevyne-ai-chat-assistant' ), __( 'Visitor messages', 'codevyne-ai-chat-assistant' ), __( 'API calls', 'codevyne-ai-chat-assistant' ), __( 'Input tokens', 'codevyne-ai-chat-assistant' ), __( 'Output tokens', 'codevyne-ai-chat-assistant' ), __( 'Services used', 'codevyne-ai-chat-assistant' ), __( 'Estimated cost (US$)', 'codevyne-ai-chat-assistant' ) ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$total = 0.0;
		foreach ( $rows as $date => $row ) {
			$total += (float) ( $row['cost_usd'] ?? 0 );
			$used   = array();
			foreach ( Providers::classes() as $id => $class ) {
				if ( ! empty( $row[ 'requests_' . $id ] ) ) {
					$used[] = $class::name() . ' ' . number_format_i18n( (float) $row[ 'requests_' . $id ] );
				}
			}
			if ( ! empty( $row['switches'] ) ) {
				/* translators: %s: number of switches */
				$used[] = sprintf( _n( '%s switch', '%s switches', (int) $row['switches'], 'codevyne-ai-chat-assistant' ), number_format_i18n( (float) $row['switches'] ) );
			}
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td><td>$%7$s</td></tr>',
				esc_html( (string) $date ),
				esc_html( number_format_i18n( (float) ( $row['messages'] ?? 0 ) ) ),
				esc_html( number_format_i18n( (float) ( $row['requests'] ?? 0 ) ) ),
				esc_html( number_format_i18n( (float) ( $row['input_tokens'] ?? 0 ) ) ),
				esc_html( number_format_i18n( (float) ( $row['output_tokens'] ?? 0 ) ) ),
				esc_html( $used ? implode( ', ', $used ) : '-' ),
				esc_html( number_format_i18n( (float) ( $row['cost_usd'] ?? 0 ), 3 ) )
			);
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html( sprintf( /* translators: %s: amount */ __( 'Total for these days: about US$%s at list prices. Each service\'s own dashboard shows the exact bill.', 'codevyne-ai-chat-assistant' ), number_format_i18n( $total, 2 ) ) ) . '</p>';
	}

	/**
	 * Sends one test request.
	 */
	public function test_connection(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'codevyne-ai-chat-assistant' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'codevynewp_ai_test' );

		$system  = array(
			array(
				'type' => 'text',
				'text' => 'You are a connection test. Reply with one short friendly sentence.',
			),
		);
		$ask     = array(
			array(
				'role'    => 'user',
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'Say hello to the team at ' . Settings::business_name() . '.',
					),
				),
			),
		);
		$lines   = array();
		$ok      = false;
		$failed  = false;
		$classes = Providers::classes();
		foreach ( Providers::order() as $id ) {
			if ( '' === Settings::provider_key( $id ) ) {
				continue;
			}
			$class = $classes[ $id ];
			try {
				$answer = ( new $class() )->reply( $system, array(), $ask, 2000 );
				$text   = '';
				foreach ( (array) $answer['content'] as $block ) {
					if ( 'text' === ( $block['type'] ?? '' ) ) {
						$text .= (string) $block['text'];
					}
				}
				/* translators: 1: service name, 2: model ID, 3: reply text */
				$lines[] = sprintf( __( '%1$s works. The model %2$s answered: %3$s', 'codevyne-ai-chat-assistant' ), $class::name(), (string) $answer['model'], trim( $text ) );
				$ok      = true;
			} catch ( \Throwable $e ) {
				$why = $e->getMessage();
				if ( str_starts_with( $why, $class::name() . ': ' ) ) {
					$why = substr( $why, strlen( $class::name() ) + 2 );
				}
				/* translators: 1: service name, 2: error message */
				$lines[] = sprintf( __( '%1$s failed: %2$s', 'codevyne-ai-chat-assistant' ), $class::name(), mb_substr( Rest_Api::mask_keys( $why ), 0, 400 ) );
				$failed  = true;
			}
		}
		if ( ! $lines ) {
			$lines[] = __( 'The test failed: no API key is saved yet.', 'codevyne-ai-chat-assistant' );
		}
		if ( $ok && ! $failed ) {
			Rest_Api::clear_error();
		}
		$message = implode( "\n", $lines );
		$ok      = $ok && ! $failed;

		set_transient(
			'codevynewp_ai_test_result_' . get_current_user_id(),
			array(
				'ok'      => $ok,
				'message' => $message,
			),
			MINUTE_IN_SECONDS * 5
		);
		wp_safe_redirect( admin_url( 'admin.php?page=codevynewp-ai-settings' ) );
		exit;
	}

	/**
	 * Clears the stored "Last chat error" notice.
	 */
	public function clear_error(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'codevyne-ai-chat-assistant' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'codevynewp_ai_clear_error' );
		Rest_Api::clear_error();
		wp_safe_redirect( admin_url( 'admin.php?page=codevynewp-ai-settings' ) );
		exit;
	}

	/**
	 * Handles row and bulk actions on the Leads screen.
	 */
	public function leads_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked below.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( '' === $action || '-1' === $action ) {
			$action = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '';
		}
		if ( ! in_array( $action, array( 'contacted', 'closed', 'new', 'delete' ), true ) || empty( $_REQUEST['lead'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-leads' );
		$ids = array_map( 'absint', (array) wp_unslash( $_REQUEST['lead'] ) );
		// phpcs:enable
		if ( 'delete' === $action ) {
			Leads::delete( $ids );
		} else {
			Leads::set_status( $ids, $action );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'codevynewp-ai-leads',
					'updated' => count( $ids ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Leads page.
	 */
	public function leads_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$table = new Leads_List_Table();
		$table->prepare_items();
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=codevynewp_ai_export' ), 'codevynewp_ai_export' );
		?>
		<div class="wrap codevynewp-ai-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Leads', 'codevyne-ai-chat-assistant' ); ?></h1>
			<a href="<?php echo esc_url( $export ); ?>" class="page-title-action"><?php esc_html_e( 'Download CSV', 'codevyne-ai-chat-assistant' ); ?></a>
			<hr class="wp-header-end">
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( ! empty( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Leads updated.', 'codevyne-ai-chat-assistant' ); ?></p></div>
			<?php endif; ?>
			<form method="get">
				<input type="hidden" name="page" value="codevynewp-ai-leads">
				<?php
				$table->search_box( __( 'Search leads', 'codevyne-ai-chat-assistant' ), 'codevynewp-ai-lead' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Handles delete actions on the Chat history screen.
	 */
	public function chats_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- checked below.
		$action = isset( $_REQUEST['codevynewp_ai_chats_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['codevynewp_ai_chats_action'] ) ) : '';
		if ( ! in_array( $action, array( 'delete', 'delete_all' ), true ) ) {
			return;
		}
		check_admin_referer( 'codevynewp_ai_chats' );
		if ( 'delete_all' === $action ) {
			Chat_Log::delete_all();
		} elseif ( ! empty( $_REQUEST['chat'] ) ) {
			Chat_Log::delete( array_map( 'absint', (array) wp_unslash( $_REQUEST['chat'] ) ) );
		}
		// phpcs:enable
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'codevynewp-ai-chats',
					'deleted' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Chat history page: a list of conversations, or one conversation.
	 */
	public function chats_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen arguments.
		$view   = isset( $_GET['chat'] ) ? absint( $_GET['chat'] ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$done   = ! empty( $_GET['deleted'] );
		// phpcs:enable
		$base = admin_url( 'admin.php?page=codevynewp-ai-chats' );
		echo '<div class="wrap codevynewp-ai-admin">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Chat history', 'codevyne-ai-chat-assistant' ) . '</h1>';
		echo '<hr class="wp-header-end">';
		if ( $done ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Chats deleted.', 'codevyne-ai-chat-assistant' ) . '</p></div>';
		}
		if ( ! Chat_Log::enabled() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Chat history is off, so new chats are not saved. You can turn it on in the settings under Chat history.', 'codevyne-ai-chat-assistant' ) . '</p></div>';
		}

		if ( $view ) {
			$chat = Chat_Log::get( $view );
			echo '<p><a href="' . esc_url( $base ) . '">&larr; ' . esc_html__( 'All chats', 'codevyne-ai-chat-assistant' ) . '</a></p>';
			if ( ! $chat ) {
				echo '<p>' . esc_html__( 'This chat was not found. It may have been deleted.', 'codevyne-ai-chat-assistant' ) . '</p></div>';
				return;
			}
			printf(
				'<p class="description">%1$s %2$s</p>',
				esc_html( sprintf( /* translators: %s: date and time */ __( 'Started %s.', 'codevyne-ai-chat-assistant' ), get_date_from_gmt( (string) $chat['started_at'], 'j M Y, g:i a' ) ) ),
				$chat['page_url'] ? esc_html__( 'Page:', 'codevyne-ai-chat-assistant' ) . ' <a href="' . esc_url( (string) $chat['page_url'] ) . '">' . esc_html( (string) $chat['page_url'] ) . '</a>' : ''
			);
			echo '<div class="codevynewp-ai-transcript">';
			foreach ( $chat['transcript'] as $turn ) {
				$role = 'visitor' === ( $turn['role'] ?? '' ) ? 'user' : 'assistant';
				printf(
					'<div class="codevynewp-ai-transcript__msg codevynewp-ai-transcript__msg--%1$s"><strong>%2$s</strong><div>%3$s</div></div>',
					esc_attr( $role ),
					'user' === $role ? esc_html__( 'Visitor', 'codevyne-ai-chat-assistant' ) : esc_html__( 'Assistant', 'codevyne-ai-chat-assistant' ),
					nl2br( esc_html( (string) ( $turn['text'] ?? '' ) ) )
				);
			}
			echo '</div>';
			echo '<form method="post" action="' . esc_url( $base ) . '">';
			wp_nonce_field( 'codevynewp_ai_chats' );
			echo '<input type="hidden" name="codevynewp_ai_chats_action" value="delete"><input type="hidden" name="chat[]" value="' . esc_attr( (string) $view ) . '">';
			submit_button( __( 'Delete this chat', 'codevyne-ai-chat-assistant' ), 'delete', 'submit', false );
			echo '</form></div>';
			return;
		}

		$per_page = 20;
		$result   = Chat_Log::query( $per_page, $paged, $search );
		echo '<form method="get"><input type="hidden" name="page" value="codevynewp-ai-chats"><p class="search-box">';
		echo '<label class="screen-reader-text" for="codevynewp-ai-chat-search">' . esc_html__( 'Search chats', 'codevyne-ai-chat-assistant' ) . '</label>';
		echo '<input type="search" id="codevynewp-ai-chat-search" name="s" value="' . esc_attr( $search ) . '"> ';
		submit_button( __( 'Search chats', 'codevyne-ai-chat-assistant' ), '', '', false );
		echo '</p></form>';

		echo '<form method="post" action="' . esc_url( $base ) . '">';
		wp_nonce_field( 'codevynewp_ai_chats' );
		echo '<table class="widefat striped"><thead><tr><td class="check-column"></td><th>' . esc_html__( 'First question', 'codevyne-ai-chat-assistant' ) . '</th><th>' . esc_html__( 'Questions', 'codevyne-ai-chat-assistant' ) . '</th><th>' . esc_html__( 'Last message', 'codevyne-ai-chat-assistant' ) . '</th><th>' . esc_html__( 'Page', 'codevyne-ai-chat-assistant' ) . '</th></tr></thead><tbody>';
		if ( ! $result['rows'] ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No chats saved yet.', 'codevyne-ai-chat-assistant' ) . '</td></tr>';
		}
		foreach ( $result['rows'] as $row ) {
			$path = (string) wp_parse_url( (string) $row['page_url'], PHP_URL_PATH );
			printf(
				'<tr><th scope="row" class="check-column"><input type="checkbox" name="chat[]" value="%1$d" aria-label="%6$s"></th><td><a href="%2$s">%3$s</a></td><td>%4$d</td><td>%5$s</td><td>%7$s</td></tr>',
				(int) $row['id'],
				esc_url( add_query_arg( 'chat', (int) $row['id'], $base ) ),
				esc_html( wp_trim_words( (string) $row['first_question'], 14 ) ),
				(int) $row['turns'],
				esc_html( get_date_from_gmt( (string) $row['updated_at'], 'j M Y, g:i a' ) ),
				esc_attr__( 'Select this chat', 'codevyne-ai-chat-assistant' ),
				esc_html( '' !== $path ? $path : '/' )
			);
		}
		echo '</tbody></table>';
		echo '<p><button type="submit" class="button" name="codevynewp_ai_chats_action" value="delete">' . esc_html__( 'Delete selected', 'codevyne-ai-chat-assistant' ) . '</button> ';
		if ( $result['total'] ) {
			echo '<button type="submit" class="button button-link-delete" name="codevynewp_ai_chats_action" value="delete_all" onclick="return window.confirm(this.dataset.confirm);" data-confirm="' . esc_attr__( 'Delete every saved chat? This cannot be undone.', 'codevyne-ai-chat-assistant' ) . '">' . esc_html__( 'Delete all chats', 'codevyne-ai-chat-assistant' ) . '</button>';
		}
		echo '</p></form>';

		$pages = (int) ceil( $result['total'] / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', $search ? add_query_arg( 's', rawurlencode( $search ), $base ) : $base ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * CSV download of all leads.
	 */
	public function export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'codevyne-ai-chat-assistant' ) );
		}
		check_admin_referer( 'codevynewp_ai_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=codevynewp-ai-leads-' . wp_date( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- BOM so Excel reads non-English text.
		$columns = array( 'id', 'created_at', 'name', 'phone', 'email', 'city', 'topic', 'message', 'source', 'status', 'page_url' );
		fputcsv( $out, $columns );
		foreach ( Leads::all() as $row ) {
			$line = array();
			foreach ( $columns as $column ) {
				$value = (string) ( $row[ $column ] ?? '' );
				// Stop spreadsheet formula injection.
				if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) && 'phone' !== $column ) {
					$value = "'" . $value;
				}
				$line[] = $value;
			}
			fputcsv( $out, $line );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Masks a key for display.
	 *
	 * @param string $key Key.
	 */
	private static function mask( string $key ): string {
		return substr( $key, 0, 7 ) . str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/**
	 * Text input row.
	 *
	 * @param string               $key   Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $help  Help text.
	 */
	private function text_row( string $key, string $label, array $s, string $help = '' ): void {
		printf(
			'<tr><th scope="row"><label for="codevynewp_ai_%1$s">%2$s</label></th><td><input type="text" id="codevynewp_ai_%1$s" name="%3$s[%1$s]" value="%4$s" class="regular-text">%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( (string) $s[ $key ] ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Textarea row.
	 *
	 * @param string               $key   Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $help  Help text.
	 * @param int                  $rows  Rows.
	 */
	private function textarea_row( string $key, string $label, array $s, string $help, int $rows ): void {
		printf(
			'<tr><th scope="row"><label for="codevynewp_ai_%1$s">%2$s</label></th><td><textarea id="codevynewp_ai_%1$s" name="%3$s[%1$s]" rows="%4$d" class="large-text">%5$s</textarea>%6$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			(int) $rows,
			esc_textarea( (string) $s[ $key ] ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Number row.
	 *
	 * @param string               $key   Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $help  Help text.
	 */
	private function number_row( string $key, string $label, array $s, string $help = '' ): void {
		printf(
			'<tr><th scope="row"><label for="codevynewp_ai_%1$s">%2$s</label></th><td><input type="number" min="1" id="codevynewp_ai_%1$s" name="%3$s[%1$s]" value="%4$d" class="small-text">%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			(int) $s[ $key ],
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Image picker row (WordPress media library).
	 *
	 * @param string               $key   Setting key holding an attachment ID.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $help  Help text.
	 */
	private function image_row( string $key, string $label, array $s, string $help ): void {
		$id  = absint( $s[ $key ] ?? 0 );
		$url = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		if ( ! $url ) {
			$id = 0;
		}
		printf(
			'<tr><th scope="row">%1$s</th><td><div class="codevynewp-ai-image-field" data-codevynewp-ai-image>'
			. '<span class="codevynewp-ai-image-field__preview"%2$s>%3$s</span>'
			. '<input type="hidden" name="%4$s[%5$s]" value="%6$s" data-codevynewp-ai-image-id>'
			. '<button type="button" class="button" data-codevynewp-ai-image-choose data-label-choose="%11$s" data-label-change="%12$s">%7$s</button> '
			. '<button type="button" class="button-link button-link-delete" data-codevynewp-ai-image-remove%8$s>%9$s</button>'
			. '</div><p class="description">%10$s</p></td></tr>',
			esc_html( $label ),
			$url ? '' : ' hidden',
			$url ? '<img src="' . esc_url( $url ) . '" alt="">' : '',
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			esc_attr( (string) $id ),
			$url ? esc_html__( 'Change image', 'codevyne-ai-chat-assistant' ) : esc_html__( 'Choose image', 'codevyne-ai-chat-assistant' ),
			$url ? '' : ' hidden',
			esc_html__( 'Remove', 'codevyne-ai-chat-assistant' ),
			esc_html( $help ),
			esc_attr__( 'Choose image', 'codevyne-ai-chat-assistant' ),
			esc_attr__( 'Change image', 'codevyne-ai-chat-assistant' )
		);
	}

	/**
	 * Checkbox row.
	 *
	 * @param string               $key   Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 * @param string               $help  Checkbox text.
	 */
	private function checkbox_row( string $key, string $label, array $s, string $help ): void {
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s[%3$s]" value="1" %4$s> %5$s</label></td></tr>',
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $help )
		);
	}

	/**
	 * Select row.
	 *
	 * @param string                $key     Setting key.
	 * @param string                $label   Label.
	 * @param array<string, mixed>  $s       Settings.
	 * @param array<string, string> $options Value => label.
	 * @param string                $help    Help text.
	 */
	private function select_row( string $key, string $label, array $s, array $options, string $help = '' ): void {
		$html = '';
		foreach ( $options as $value => $text ) {
			$html .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $value ), selected( (string) $s[ $key ], (string) $value, false ), esc_html( $text ) );
		}
		printf(
			'<tr><th scope="row"><label for="codevynewp_ai_%1$s">%2$s</label></th><td><select id="codevynewp_ai_%1$s" name="%3$s[%1$s]">%4$s</select>%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			$html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Page picker row.
	 *
	 * @param string               $key   Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 * @param array<int, \WP_Post> $pages Pages.
	 * @param string               $help  Help text.
	 */
	private function page_row( string $key, string $label, array $s, array $pages, string $help ): void {
		$options = array( '0' => __( '(none)', 'codevyne-ai-chat-assistant' ) );
		foreach ( $pages as $page ) {
			$options[ (string) $page->ID ] = $page->post_title . ( 'publish' !== $page->post_status ? ' (' . $page->post_status . ')' : '' );
		}
		$s[ $key ] = (string) (int) $s[ $key ];
		$this->select_row( $key, $label, $s, $options, $help );
	}

	/**
	 * Colour picker row.
	 *
	 * @param string               $key   Setting key.
	 * @param string               $label Label.
	 * @param array<string, mixed> $s     Settings.
	 */
	private function color_row( string $key, string $label, array $s ): void {
		$default = Settings::defaults()[ $key ];
		printf(
			'<tr><th scope="row"><label for="codevynewp_ai_%1$s">%2$s</label></th><td><input type="text" id="codevynewp_ai_%1$s" name="%3$s[%1$s]" value="%4$s" class="codevynewp-ai-color" data-default-color="%5$s"></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( (string) $s[ $key ] ),
			esc_attr( (string) $default )
		);
	}
}
