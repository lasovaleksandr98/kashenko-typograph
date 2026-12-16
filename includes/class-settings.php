<?php
/**
 * Страница настроек.
 *
 * @package KashenkoTypograph
 */

namespace Kashenko\Typograph;

defined( 'ABSPATH' ) || exit;

/**
 * Настройки плагина.
 */
final class Settings {

	/**
	 * Слаг страницы настроек.
	 */
	public const PAGE = 'kashenko-typograph';

	/**
	 * Параметр формы проверки.
	 */
	private const PREVIEW_NONCE = 'kt_preview';

	/**
	 * Вешает хуки админки.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( KASHENKO_TYPOGRAPH_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Стили страницы настроек.
	 *
	 * @param string $hook Текущая страница админки.
	 */
	public static function enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}

		wp_register_style( 'kashenko-typograph', false, array(), KASHENKO_TYPOGRAPH_VERSION );
		wp_enqueue_style( 'kashenko-typograph' );

		wp_add_inline_style(
			'kashenko-typograph',
			'.kt-field{margin-bottom:6px;display:block}' .
			'.kt-field label{display:block}' .
			'.kt-short-word{width:70px}' .
			'.kt-own-words{display:block;margin:10px 0 4px}' .
			'.kt-result{margin-top:8px}'
		);
	}

	/**
	 * Пункт меню «Настройки → KashenkoTypograph».
	 */
	public static function add_page() {
		add_options_page(
			'KashenkoTypograph',
			'KashenkoTypograph',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Регистрирует опцию.
	 */
	public static function register() {
		register_setting(
			'kashenko_typograph',
			Typographer::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => Typographer::defaults(),
			)
		);
	}

	/**
	 * Ссылка «Настройки» в списке плагинов.
	 *
	 * @param array $links Ссылки.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Настройки', 'kashenko-typograph' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Публичные типы записей.
	 *
	 * @return array<string, \WP_Post_Type>
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );

		unset( $types['attachment'] );

		return $types;
	}

	/**
	 * Сохранение настроек.
	 *
	 * @param mixed $input Пришедшие данные.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = Typographer::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = $defaults;

		$out['enabled'] = empty( $input['enabled'] ) ? 0 : 1;

		$out['post_types'] = array();

		$valid = self::post_types();

		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $post_type ) {
				$post_type = sanitize_key( $post_type );

				if ( isset( $valid[ $post_type ] ) ) {
					$out['post_types'][] = $post_type;
				}
			}
		}

		foreach ( array_keys( $defaults['areas'] ) as $area ) {
			$out['areas'][ $area ] = empty( $input['areas'][ $area ] ) ? 0 : 1;
		}

		$flags = array(
			'quotes',
			'dash',
			'ellipsis',
			'nbsp_number',
			'nbsp_initial',
			'nbsp_mdash',
			'special',
			'preposition',
			'full_page',
		);

		foreach ( $flags as $flag ) {
			$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		$out['short_word'] = isset( $input['short_word'] )
			? max( 0, min( 5, (int) $input['short_word'] ) )
			: 0;

		$out['preposition_extra'] = isset( $input['preposition_extra'] )
			? sanitize_textarea_field( (string) $input['preposition_extra'] )
			: '';

		$out['exclude_fields'] = isset( $input['exclude_fields'] )
			? sanitize_textarea_field( (string) $input['exclude_fields'] )
			: $defaults['exclude_fields'];

		Typographer::flush();

		return $out;
	}

	/**
	 * Страница настроек.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options = Typographer::options();
		$preview = self::handle_preview();
		$name    = Typographer::OPTION;
		$url     = admin_url( 'options-general.php?page=' . self::PAGE );
		?>
		<div class="wrap">
			<h1>KashenkoTypograph</h1>

			<p>
				<?php
				esc_html_e(
					'Автоматическая типографика русского текста на выводе: неразрывные пробелы после предлогов и союзов, длинные тире, кавычки-ёлочки, многоточия. В базу текст не пишется — редактор остаётся чистым.',
					'kashenko-typograph'
				);
				?>
			</p>

			<?php if ( empty( $options['enabled'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p><?php esc_html_e( 'Типограф выключен. Включите его и выберите типы записей ниже.', 'kashenko-typograph' ); ?></p>
				</div>
			<?php elseif ( empty( $options['post_types'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p><?php esc_html_e( 'Типограф включён, но не выбран ни один тип записи — сейчас он ничего не обрабатывает.', 'kashenko-typograph' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'kashenko_typograph' ); ?>

				<h2><?php esc_html_e( 'Включение', 'kashenko-typograph' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Типограф', 'kashenko-typograph' ); ?></th>
						<td>
							<span class="kt-field">
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( ! empty( $options['enabled'] ) ); ?>>
									<?php esc_html_e( 'Включить типограф', 'kashenko-typograph' ); ?>
								</label>
							</span>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Типы записей', 'kashenko-typograph' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Типограф работает только для отмеченных типов. Пока ничего не отмечено — текст не обрабатывается.', 'kashenko-typograph' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Обрабатывать', 'kashenko-typograph' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( self::post_types() as $post_type ) : ?>
									<span class="kt-field">
										<label>
											<input type="checkbox"
												name="<?php echo esc_attr( $name ); ?>[post_types][]"
												value="<?php echo esc_attr( $post_type->name ); ?>"
												<?php checked( in_array( $post_type->name, (array) $options['post_types'], true ) ); ?>>
											<?php echo esc_html( $post_type->labels->name ); ?>
											<code><?php echo esc_html( $post_type->name ); ?></code>
										</label>
									</span>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Что обрабатывать', 'kashenko-typograph' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Режим', 'kashenko-typograph' ); ?></th>
						<td>
							<span class="kt-field">
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[full_page]" value="1" <?php checked( ! empty( $options['full_page'] ) ); ?>>
									<?php esc_html_e( 'Типографировать всю страницу целиком', 'kashenko-typograph' ); ?>
								</label>
							</span>
							<p class="description">
								<?php
								esc_html_e(
									'Нужно для текста, зашитого прямо в шаблонах темы, — он обрабатывается вместе с готовым HTML. Когда режим включён, галочки «Области» ниже не используются. Страницы кэшируются, поэтому обработка выполняется один раз при генерации кэша.',
									'kashenko-typograph'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Области', 'kashenko-typograph' ); ?></th>
						<td>
							<fieldset>
								<?php
								$areas = array(
									'content'     => __( 'Контент записей и страниц', 'kashenko-typograph' ) . ' (<code>the_content</code>)',
									'acf_wysiwyg' => __( 'Поля ACF: визуальный редактор', 'kashenko-typograph' ) . ' (<code>wysiwyg</code>)',
									'acf_text'    => __( 'Поля ACF: строка и текстовая область', 'kashenko-typograph' ) . ' (<code>text</code>, <code>textarea</code>)',
									'title'       => __( 'Заголовки записей', 'kashenko-typograph' ) . ' (<code>the_title</code>)',
									'excerpt'     => __( 'Анонсы', 'kashenko-typograph' ) . ' (<code>the_excerpt</code>)',
								);

								foreach ( $areas as $area => $label ) :
									?>
									<span class="kt-field">
										<label>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[areas][<?php echo esc_attr( $area ); ?>]" value="1" <?php checked( ! empty( $options['areas'][ $area ] ) ); ?>>
											<?php echo wp_kses_post( $label ); ?>
										</label>
									</span>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Правила типографики', 'kashenko-typograph' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Предлоги и союзы', 'kashenko-typograph' ); ?></th>
						<td>
							<span class="kt-field">
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[preposition]" value="1" <?php checked( ! empty( $options['preposition'] ) ); ?>>
									<?php esc_html_e( 'Клеить предлоги и союзы к следующему слову, частицы — к предыдущему', 'kashenko-typograph' ); ?>
								</label>
							</span>
							<p class="description">
								<?php
								esc_html_e(
									'Работает по словарю, а не по длине: «для вас», «или он», «через день», «между нами», «согласно приказу», «в течение месяца», «подходит ли». Так же обрабатываются «в соответствии», «в том числе», «за счёт».',
									'kashenko-typograph'
								);
								?>
							</p>
							<label class="kt-own-words" for="kt-own-words"><?php esc_html_e( 'Свои слова', 'kashenko-typograph' ); ?></label>
							<textarea id="kt-own-words" name="<?php echo esc_attr( $name ); ?>[preposition_extra]" rows="3" class="large-text code" placeholder="<?php esc_attr_e( 'например, также, поэтому, которые', 'kashenko-typograph' ); ?>"><?php echo esc_textarea( (string) $options['preposition_extra'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Дополнительные слова, после которых нужен неразрывный пробел: через запятую или по одному в строке.', 'kashenko-typograph' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Короткие слова', 'kashenko-typograph' ); ?></th>
						<td>
							<label>
								<?php esc_html_e( 'Короткие слова до', 'kashenko-typograph' ); ?>
								<input type="number" min="0" max="5" step="1" class="kt-short-word"
									name="<?php echo esc_attr( $name ); ?>[short_word]"
									value="<?php echo esc_attr( (int) $options['short_word'] ); ?>">
								<?php esc_html_e( 'символов', 'kashenko-typograph' ); ?>
							</label>
							<p class="description">
								<?php
								esc_html_e(
									'Дополнительное правило по длине: клеит любые слова короче N символов. 0 — выключено, и это рекомендуемый режим: словарь выше точнее. Ставьте 2–3, только если нужен запас для незнакомых слов.',
									'kashenko-typograph'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Дополнительно', 'kashenko-typograph' ); ?></th>
						<td>
							<fieldset>
								<?php
								$extra = array(
									'nbsp_number'  => __( 'Числа и единицы: «45 000 руб.», «10 лет»', 'kashenko-typograph' ),
									'nbsp_initial' => __( 'Инициалы: «И. И. Иванов»', 'kashenko-typograph' ),
									'nbsp_mdash'   => __( 'Пробелы вокруг тире', 'kashenko-typograph' ),
									'quotes'       => __( 'Кавычки-ёлочки «…» и „…“', 'kashenko-typograph' ),
									'dash'         => __( 'Тире и дефисы: «-» между словами → «—»', 'kashenko-typograph' ),
									'ellipsis'     => __( 'Многоточие: «...» → «…»', 'kashenko-typograph' ),
									'special'      => __( 'Спецсимволы: ©, ®, ™, ±, ×', 'kashenko-typograph' ),
								);

								foreach ( $extra as $flag => $label ) :
									?>
									<span class="kt-field">
										<label>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $flag ); ?>]" value="1" <?php checked( ! empty( $options[ $flag ] ) ); ?>>
											<?php echo esc_html( $label ); ?>
										</label>
									</span>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Исключения для полей ACF', 'kashenko-typograph' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Не обрабатывать поля', 'kashenko-typograph' ); ?></th>
						<td>
							<textarea name="<?php echo esc_attr( $name ); ?>[exclude_fields]" rows="4" class="large-text code"><?php echo esc_textarea( (string) $options['exclude_fields'] ); ?></textarea>
							<p class="description">
								<?php
								esc_html_e(
									'Имена полей ACF через запятую. Нужны для служебных полей, которые выводятся внутрь class, id, href или CSS: неразрывный пробел там ломает вёрстку и ссылки. Поддерживаются шаблоны со звёздочкой: *_link — любое поле, оканчивающееся на _link. Значения, похожие на URL, CSS или JSON, пропускаются автоматически.',
									'kashenko-typograph'
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Проверка', 'kashenko-typograph' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Вставьте текст и посмотрите результат. На настройки не влияет и ничего не сохраняет.', 'kashenko-typograph' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( $url ); ?>">
				<?php wp_nonce_field( self::PREVIEW_NONCE ); ?>
				<textarea name="kt_preview_text" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Пройдите высокоточную диагностику и узнайте подходит ли вам коррекция с Wavelight Плюс', 'kashenko-typograph' ); ?>"><?php echo isset( $_POST['kt_preview_text'] ) ? esc_textarea( wp_unslash( $_POST['kt_preview_text'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing ?></textarea>
				<p>
					<button type="submit" name="kt_preview" value="1" class="button button-secondary">
						<?php esc_html_e( 'Проверить', 'kashenko-typograph' ); ?>
					</button>
				</p>
			</form>

			<?php if ( null !== $preview ) : ?>
				<h3><?php esc_html_e( 'Результат', 'kashenko-typograph' ); ?></h3>
				<textarea rows="5" class="large-text code kt-result" readonly><?php echo esc_textarea( $preview ); ?></textarea>
				<p class="description">
					<?php
					printf(
						/* translators: %s: HTML-сущность &nbsp; */
						esc_html__( 'Неразрывные пробелы показаны как %s, чтобы их было видно.', 'kashenko-typograph' ),
						'<code>&amp;nbsp;</code>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Обрабатывает форму проверки.
	 *
	 * @return string|null Результат или null, если формы не было.
	 */
	private static function handle_preview() {
		if ( empty( $_POST['kt_preview'] ) ) {
			return null;
		}

		check_admin_referer( self::PREVIEW_NONCE );

		$text = isset( $_POST['kt_preview_text'] ) ? (string) wp_unslash( $_POST['kt_preview_text'] ) : '';

		if ( '' === trim( $text ) ) {
			return null;
		}

		return str_replace( "\u{00A0}", '&nbsp;', Typographer::preview( $text ) );
	}
}