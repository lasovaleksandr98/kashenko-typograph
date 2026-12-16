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
	 * Вешает хуки админки.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KASHENKO_TYPOGRAPH_FILE ), array( __CLASS__, 'action_links' ) );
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

		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Настройки</a>' );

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

		foreach ( array( 'quotes', 'dash', 'ellipsis', 'nbsp_number', 'nbsp_initial', 'nbsp_mdash', 'special', 'preposition', 'full_page' ) as $flag ) {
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

		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		?>
		<div class="wrap">
			<h1>KashenkoTypograph</h1>

			<p>
				Автоматическая типографика русского текста на выводе: неразрывные пробелы
				после предлогов и&nbsp;союзов («и&nbsp;узнайте», «подходит&nbsp;ли»,
				«с&nbsp;Wavelight»), длинные тире, кавычки-ёлочки, многоточия.
				В&nbsp;базу текст не&nbsp;пишется — редактор остаётся чистым.
			</p>

			<?php if ( empty( $options['enabled'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p>Типограф выключен. Включите его и выберите типы записей ниже.</p>
				</div>
			<?php elseif ( empty( $options['post_types'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p>Типограф включён, но не выбран ни один тип записи — сейчас он ничего не обрабатывает.</p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'kashenko_typograph' ); ?>

				<h2>Включение</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Типограф</th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[enabled]" value="1" <?php checked( ! empty( $options['enabled'] ) ); ?>>
								Включить типограф
							</label>
						</td>
					</tr>
				</table>

				<h2>Типы записей</h2>
				<p class="description">Типограф работает только для отмеченных типов. Пока ничего не отмечено — текст не обрабатывается.</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Обрабатывать</th>
						<td>
							<fieldset>
								<?php foreach ( self::post_types() as $post_type ) : ?>
									<label style="display:block;margin-bottom:6px;">
										<input type="checkbox"
											name="<?php echo esc_attr( Typographer::OPTION ); ?>[post_types][]"
											value="<?php echo esc_attr( $post_type->name ); ?>"
											<?php checked( in_array( $post_type->name, (array) $options['post_types'], true ) ); ?>>
										<?php echo esc_html( $post_type->labels->name ); ?>
										<code><?php echo esc_html( $post_type->name ); ?></code>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2>Что обрабатывать</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Режим</th>
						<td>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[full_page]" value="1" <?php checked( ! empty( $options['full_page'] ) ); ?>>
								Типографировать всю страницу целиком
							</label>
							<p class="description">
								Нужно для текста, зашитого прямо в шаблонах темы, — он обрабатывается вместе
								с готовым HTML. Когда режим включён, галочки «Области» ниже не используются.
								Страницы кэшируются, поэтому обработка выполняется один раз при генерации кэша.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Области</th>
						<td>
							<fieldset>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[areas][content]" value="1" <?php checked( ! empty( $options['areas']['content'] ) ); ?>>
									Контент записей и страниц (<code>the_content</code>)
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[areas][acf_wysiwyg]" value="1" <?php checked( ! empty( $options['areas']['acf_wysiwyg'] ) ); ?>>
									Поля ACF: визуальный редактор (<code>wysiwyg</code>) — тексты статей и блоков
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[areas][acf_text]" value="1" <?php checked( ! empty( $options['areas']['acf_text'] ) ); ?>>
									Поля ACF: строка и текстовая область (<code>text</code>, <code>textarea</code>)
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[areas][title]" value="1" <?php checked( ! empty( $options['areas']['title'] ) ); ?>>
									Заголовки записей (<code>the_title</code>)
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[areas][excerpt]" value="1" <?php checked( ! empty( $options['areas']['excerpt'] ) ); ?>>
									Анонсы (<code>the_excerpt</code>)
								</label>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2>Правила типографики</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Предлоги и союзы</th>
						<td>
							<label style="display:block;margin-bottom:8px;">
								<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[preposition]" value="1" <?php checked( ! empty( $options['preposition'] ) ); ?>>
								Клеить предлоги и&nbsp;союзы к&nbsp;следующему слову, частицы — к&nbsp;предыдущему
							</label>
							<p class="description">
								Работает по словарю, а не по длине: «для&nbsp;вас», «или&nbsp;он»,
								«через&nbsp;день», «между&nbsp;нами», «согласно&nbsp;приказу»,
								«в&nbsp;течение&nbsp;месяца», «подходит&nbsp;ли». Так же обрабатываются
								«в&nbsp;соответствии», «в&nbsp;том&nbsp;числе», «за&nbsp;счёт».
							</p>
							<label style="display:block;margin:10px 0 4px;">Свои слова</label>
							<textarea name="<?php echo esc_attr( Typographer::OPTION ); ?>[preposition_extra]" rows="3" class="large-text code" placeholder="например, также, поэтому, которые"><?php echo esc_textarea( (string) $options['preposition_extra'] ); ?></textarea>
							<p class="description">
								Дополнительные слова, после которых нужен неразрывный пробел: через запятую
								или по одному в строке.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Короткие слова</th>
						<td>
							<label>
								Короткие слова до
								<input type="number" min="0" max="5" step="1" style="width:70px"
									name="<?php echo esc_attr( Typographer::OPTION ); ?>[short_word]"
									value="<?php echo esc_attr( (int) $options['short_word'] ); ?>">
								символов
							</label>
							<p class="description">
								Дополнительное правило по длине: клеит любые слова короче N символов.
								<code>0</code> — выключено, и это рекомендуемый режим: словарь выше точнее.
								Ставьте <code>2–3</code>, только если нужен «запас» для незнакомых слов.
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Дополнительно</th>
						<td>
							<fieldset>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[nbsp_number]" value="1" <?php checked( ! empty( $options['nbsp_number'] ) ); ?>>
									Числа и единицы: «45&nbsp;000&nbsp;руб.», «10&nbsp;лет»
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[nbsp_initial]" value="1" <?php checked( ! empty( $options['nbsp_initial'] ) ); ?>>
									Инициалы: «И.&nbsp;И.&nbsp;Иванов»
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[nbsp_mdash]" value="1" <?php checked( ! empty( $options['nbsp_mdash'] ) ); ?>>
									Пробелы вокруг тире
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[quotes]" value="1" <?php checked( ! empty( $options['quotes'] ) ); ?>>
									Кавычки-ёлочки «…» и „…“
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[dash]" value="1" <?php checked( ! empty( $options['dash'] ) ); ?>>
									Тире и дефисы: «-» между словами → «—»
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[ellipsis]" value="1" <?php checked( ! empty( $options['ellipsis'] ) ); ?>>
									Многоточие: «...» → «…»
								</label>
								<label style="display:block;margin-bottom:6px;">
									<input type="checkbox" name="<?php echo esc_attr( Typographer::OPTION ); ?>[special]" value="1" <?php checked( ! empty( $options['special'] ) ); ?>>
									Спецсимволы: ©, ®, ™, ±, ×
								</label>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2>Исключения для полей ACF</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Не обрабатывать поля</th>
						<td>
							<textarea name="<?php echo esc_attr( Typographer::OPTION ); ?>[exclude_fields]" rows="4" class="large-text code"><?php echo esc_textarea( (string) $options['exclude_fields'] ); ?></textarea>
							<p class="description">
								Имена полей ACF через запятую. Нужны для служебных полей, которые выводятся
								внутрь <code>class</code>, <code>id</code>, <code>href</code> или CSS:
								неразрывный пробел там ломает вёрстку и ссылки.
								Поддерживаются шаблоны со звёздочкой: <code>*_link</code> — любое поле,
								оканчивающееся на <code>_link</code>.
								Значения, похожие на URL, CSS или JSON, пропускаются автоматически.
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>

			<h2>Проверка</h2>
			<p class="description">Вставьте текст и посмотрите результат. На настройки не влияет и ничего не сохраняет.</p>

			<form method="post" action="<?php echo esc_url( $url ); ?>">
				<?php wp_nonce_field( 'kt_preview' ); ?>
				<textarea name="kt_preview_text" rows="4" class="large-text" placeholder="Пройдите высокоточную диагностику и узнайте подходит ли вам коррекция с Wavelight Плюс"><?php echo isset( $_POST['kt_preview_text'] ) ? esc_textarea( wp_unslash( $_POST['kt_preview_text'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing ?></textarea>
				<p>
					<button type="submit" name="kt_preview" value="1" class="button button-secondary">Проверить</button>
				</p>
			</form>

			<?php if ( null !== $preview ) : ?>
				<h3>Результат</h3>
				<textarea rows="5" class="large-text code" readonly><?php echo esc_textarea( $preview ); ?></textarea>
				<p class="description">Неразрывные пробелы показаны как <code>&amp;nbsp;</code>, чтобы их было видно.</p>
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

		check_admin_referer( 'kt_preview' );

		$text = isset( $_POST['kt_preview_text'] ) ? (string) wp_unslash( $_POST['kt_preview_text'] ) : '';

		if ( '' === trim( $text ) ) {
			return null;
		}

		$result = Typographer::preview( $text );

		return str_replace( "\u{00A0}", '&nbsp;', $result );
	}
}