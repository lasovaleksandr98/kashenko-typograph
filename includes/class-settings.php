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

		$valid      = self::post_types();
		$areas_keys = array_keys( $defaults['areas'] );
		$type_flags = array_merge( array( 'full_page' ), $areas_keys );

		if ( isset( $input['per_type'] ) && is_array( $input['per_type'] ) ) {
			/*
			 * Новый формат: матрица «тип записи × область».
			 *
			 * Строку строим для КАЖДОГО публичного типа: пустая строка
			 * в POST означает, что у типа сняты все галочки, и тип
			 * должен стать выключенным, а не унаследовать общие areas.
			 */
			$out['per_type']   = array();
			$out['post_types'] = array();

			foreach ( array_keys( $valid ) as $type ) {
				$row = isset( $input['per_type'][ $type ] ) && is_array( $input['per_type'][ $type ] )
					? $input['per_type'][ $type ]
					: array();

				$clean = array();
				$any   = false;

				foreach ( $type_flags as $flag ) {
					$clean[ $flag ] = empty( $row[ $flag ] ) ? 0 : 1;
					$any            = $any || $clean[ $flag ];
				}

				$out['per_type'][ $type ] = $clean;

				if ( $any ) {
					$out['post_types'][] = $type;
				}
			}
		} else {
			/* Старый формат: post_types + общие areas. */
			$out['post_types'] = array();

			if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
				foreach ( $input['post_types'] as $post_type ) {
					$post_type = sanitize_key( $post_type );

					if ( isset( $valid[ $post_type ] ) ) {
						$out['post_types'][] = $post_type;
					}
				}
			}

			foreach ( $areas_keys as $area ) {
				$out['areas'][ $area ] = empty( $input['areas'][ $area ] ) ? 0 : 1;
			}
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
			'range',
			'abbreviation',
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

		$out['exclude_ids'] = isset( $input['exclude_ids'] )
			? trim( (string) preg_replace( '/[^0-9,\s]+/', '', (string) $input['exclude_ids'] ) )
			: $defaults['exclude_ids'];

		$out['exclude_slugs'] = isset( $input['exclude_slugs'] )
			? sanitize_textarea_field( (string) $input['exclude_slugs'] )
			: $defaults['exclude_slugs'];

		$out['exclude_templates'] = isset( $input['exclude_templates'] )
			? sanitize_textarea_field( (string) $input['exclude_templates'] )
			: $defaults['exclude_templates'];

		$out['exclude_selectors'] = isset( $input['exclude_selectors'] )
			? sanitize_textarea_field( (string) $input['exclude_selectors'] )
			: $defaults['exclude_selectors'];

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
					<?php esc_html_e( 'Типограф работает только по отмеченным типам записей. «Вся страница» обрабатывает готовый HTML целиком — вместе с текстом шаблонов темы; тогда области ниже для этого типа не используются. Если «Вся страница» выключена, работают отмеченные области.', 'kashenko-typograph' ); ?>
				</p>
				<table class="widefat striped kt-matrix" role="presentation">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Тип записи', 'kashenko-typograph' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Вся страница', 'kashenko-typograph' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Контент', 'kashenko-typograph' ); ?></th>
							<th scope="col"><?php esc_html_e( 'ACF wysiwyg', 'kashenko-typograph' ); ?></th>
							<th scope="col"><?php esc_html_e( 'ACF text', 'kashenko-typograph' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Заголовки', 'kashenko-typograph' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Анонсы', 'kashenko-typograph' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( self::post_types() as $post_type ) : ?>
							<?php
							$config  = Typographer::type_config( $post_type->name );
							$enabled = in_array( $post_type->name, (array) $options['post_types'], true );
							$has_row = isset( $options['per_type'][ $post_type->name ] );

							/*
							 * Старые настройки (без per_type): тип, которого нет
							 * в post_types, показываем снятым — иначе глобальные
							 * areas/full_page выглядели бы как включённые у всех.
							 */
							if ( ! $has_row && ! $enabled ) {
								$config = array(
									'full_page' => 0,
									'areas'     => array_fill_keys( array_keys( $options['areas'] ), 0 ),
								);
							}
							?>
							<tr>
								<td>
									<label>
										<strong><?php echo esc_html( $post_type->labels->name ); ?></strong>
										<code><?php echo esc_html( $post_type->name ); ?></code>
									</label>
								</td>
								<td>
									<input type="checkbox"
										name="<?php echo esc_attr( $name ); ?>[per_type][<?php echo esc_attr( $post_type->name ); ?>][full_page]"
										value="1"
										<?php checked( ! empty( $config['full_page'] ) ); ?>>
								</td>
								<?php foreach ( array( 'content', 'acf_wysiwyg', 'acf_text', 'title', 'excerpt' ) as $area ) : ?>
									<td>
										<input type="checkbox"
											name="<?php echo esc_attr( $name ); ?>[per_type][<?php echo esc_attr( $post_type->name ); ?>][<?php echo esc_attr( $area ); ?>]"
											value="1"
											<?php checked( ! empty( $config['areas'][ $area ] ) ); ?>>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">
					<?php esc_html_e( 'Подсказка: «Вся страница» нужна, когда текст зашит в шаблонах темы. Для записей обычно достаточно «Контент» + ACF. Если ничего не отмечено у всех типов — текст не обрабатывается.', 'kashenko-typograph' ); ?>
				</p>

				<h2><?php esc_html_e( 'Исключения', 'kashenko-typograph' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'ID записей', 'kashenko-typograph' ); ?></th>
						<td>
							<input type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[exclude_ids]" value="<?php echo esc_attr( (string) $options['exclude_ids'] ); ?>">
							<p class="description">
								<?php esc_html_e( 'Страницы, которые не типографируются совсем: ID через запятую, например 1088, 2139.', 'kashenko-typograph' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ярлыки записей', 'kashenko-typograph' ); ?></th>
						<td>
							<input type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[exclude_slugs]" value="<?php echo esc_attr( (string) $options['exclude_slugs'] ); ?>">
							<p class="description">
								<?php esc_html_e( 'Ярлыки (slug) через запятую, например price, contacts.', 'kashenko-typograph' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Шаблоны', 'kashenko-typograph' ); ?></th>
						<td>
							<input type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[exclude_templates]" value="<?php echo esc_attr( (string) $options['exclude_templates'] ); ?>">
							<p class="description">
								<?php esc_html_e( 'Имена шаблонов через запятую, например page-pris.php. Достаточно имени файла.', 'kashenko-typograph' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'CSS-селекторы', 'kashenko-typograph' ); ?></th>
						<td>
							<textarea name="<?php echo esc_attr( $name ); ?>[exclude_selectors]" rows="3" class="large-text code" placeholder=".no-typograph, .price-table, #code"><?php echo esc_textarea( (string) $options['exclude_selectors'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Блоки, которые не типографируются в режиме «вся страница». Простые селекторы: .класс, #id, тег, [атрибут], [атрибут="значение"]. Через запятую или с новой строки.', 'kashenko-typograph' ); ?>
							</p>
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
									'abbreviation' => __( 'Сокращения: «т.е.», «т.д.», «и др.», «г.», «ул.» — неразрывный пробел после', 'kashenko-typograph' ),
									'range'        => __( 'Диапазоны чисел: «10-15» → «10–15»', 'kashenko-typograph' ),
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
				<textarea name="kt_preview_text" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Пройдите высокоточную диагностику и узнайте подходит ли вам коррекция с Wavelight Плюс', 'kashenko-typograph' ); ?>"><?php echo isset( $_POST['kt_preview_text'] ) ? esc_textarea( sanitize_textarea_field( wp_unslash( $_POST['kt_preview_text'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing ?></textarea>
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

		$text = isset( $_POST['kt_preview_text'] )
			? sanitize_textarea_field( wp_unslash( $_POST['kt_preview_text'] ) )
			: '';

		if ( '' === trim( $text ) ) {
			return null;
		}

		return str_replace( "\u{00A0}", '&nbsp;', Typographer::preview( $text ) );
	}
}