<?php
/**
 * Plugin Name:       Art WooCommerce Russian Cities CPT
 * Plugin URI:        https://wpruse.ru/
 * Description:       Плагин создает Custom Post Type для городов России с почтовыми индексами. Позволяет управлять городами через админ-панель и интегрируется с WooCommerce.
 * Version:           2.0
 * Author:            Artem Abramovich
 * Author URI:        https://wpruse.ru/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       art-russian-cities
 * Domain Path:       /languages
 *
 * WC requires at least: 3.3.0
 * WC tested up to: 8.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Основной класс плагина
 */
class Art_Russian_Cities_CPT {

	/**
	 * Singleton instance
	 */
	private static $instance = null;

	/**
	 * Post type slug
	 */
	const POST_TYPE = 'russian_city';

	/**
	 * Meta key для почтового индекса
	 */
	const META_POSTAL_CODE = '_postal_code';

	/**
	 * Meta key для региона/области
	 */
	const META_REGION = '_region';

	/**
	 * Получить экземпляр класса
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Конструктор
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Инициализация хуков
	 */
	private function init_hooks() {
		// Регистрация CPT
		add_action( 'init', array( $this, 'register_post_type' ) );

		// Добавление мета-боксов
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );

		// Сохранение мета-данных
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_boxes' ), 10, 2 );

		// Добавление колонок в админке
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'fill_admin_columns' ), 10, 2 );

		// Сделать колонки сортируемыми
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( $this, 'sortable_columns' ) );

		// Добавление noindex мета-тега
		add_action( 'wp_head', array( $this, 'add_noindex_meta' ) );

		// Интеграция с WooCommerce
		add_filter( 'woocommerce_states', array( $this, 'woocommerce_states_integration' ) );

		// Активация плагина
		register_activation_hook( __FILE__, array( $this, 'activate' ) );

		// Добавление страницы настроек
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );

		// AJAX для импорта городов
		add_action( 'wp_ajax_import_russian_cities', array( $this, 'ajax_import_cities' ) );
	}

	/**
	 * Регистрация Custom Post Type
	 */
	public function register_post_type() {
		$labels = array(
			'name'                  => 'Города России',
			'singular_name'         => 'Город',
			'menu_name'             => 'Города России',
			'name_admin_bar'        => 'Город',
			'add_new'               => 'Добавить новый',
			'add_new_item'          => 'Добавить новый город',
			'new_item'              => 'Новый город',
			'edit_item'             => 'Редактировать город',
			'view_item'             => 'Просмотреть город',
			'all_items'             => 'Все города',
			'search_items'          => 'Искать города',
			'parent_item_colon'     => 'Родительский город:',
			'not_found'             => 'Города не найдены.',
			'not_found_in_trash'    => 'В корзине городов не найдено.',
			'featured_image'        => 'Изображение города',
			'set_featured_image'    => 'Установить изображение города',
			'remove_featured_image' => 'Удалить изображение города',
			'use_featured_image'    => 'Использовать как изображение города',
			'archives'              => 'Архив городов',
			'insert_into_item'      => 'Вставить в город',
			'uploaded_to_this_item' => 'Загружено для этого города',
			'filter_items_list'     => 'Фильтр списка городов',
			'items_list_navigation' => 'Навигация по списку городов',
			'items_list'            => 'Список городов',
		);

		$args = array(
			'labels'             => $labels,
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'russian-cities' ),
			'capability_type'    => 'post',
			'has_archive'        => true,
			'hierarchical'       => false,
			'menu_position'      => 20,
			'menu_icon'          => 'dashicons-location-alt',
			'supports'           => array( 'title', 'editor' ),
			'show_in_rest'       => true, // Для Gutenberg
		);

		register_post_type( self::POST_TYPE, $args );
	}

	/**
	 * Добавление мета-боксов
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'russian_city_details',
			'Детали города',
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Отображение мета-бокса
	 */
	public function render_meta_box( $post ) {
		// Добавляем nonce для безопасности
		wp_nonce_field( 'russian_city_meta_box', 'russian_city_meta_box_nonce' );

		// Получаем текущие значения
		$postal_code = get_post_meta( $post->ID, self::META_POSTAL_CODE, true );
		$region = get_post_meta( $post->ID, self::META_REGION, true );

		?>
		<table class="form-table">
			<tr>
				<th><label for="postal_code">Почтовый индекс:</label></th>
				<td>
					<input type="text"
						   id="postal_code"
						   name="postal_code"
						   value="<?php echo esc_attr( $postal_code ); ?>"
						   class="regular-text"
						   placeholder="Например: 101000">
					<p class="description">Укажите основной почтовый индекс города (6 цифр)</p>
				</td>
			</tr>
			<tr>
				<th><label for="region">Регион/Область:</label></th>
				<td>
					<input type="text"
						   id="region"
						   name="region"
						   value="<?php echo esc_attr( $region ); ?>"
						   class="regular-text"
						   placeholder="Например: Московская область">
					<p class="description">Укажите регион или область, к которому относится город</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Сохранение данных мета-бокса
	 */
	public function save_meta_boxes( $post_id, $post ) {
		// Проверка nonce
		if ( ! isset( $_POST['russian_city_meta_box_nonce'] ) ||
		     ! wp_verify_nonce( $_POST['russian_city_meta_box_nonce'], 'russian_city_meta_box' ) ) {
			return;
		}

		// Проверка автосохранения
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Проверка прав пользователя
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Сохранение почтового индекса
		if ( isset( $_POST['postal_code'] ) ) {
			$postal_code = sanitize_text_field( $_POST['postal_code'] );
			update_post_meta( $post_id, self::META_POSTAL_CODE, $postal_code );
		}

		// Сохранение региона
		if ( isset( $_POST['region'] ) ) {
			$region = sanitize_text_field( $_POST['region'] );
			update_post_meta( $post_id, self::META_REGION, $region );
		}
	}

	/**
	 * Добавление колонок в списке постов
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		$new_columns['cb'] = $columns['cb'];
		$new_columns['title'] = 'Название города';
		$new_columns['postal_code'] = 'Почтовый индекс';
		$new_columns['region'] = 'Регион';
		$new_columns['date'] = $columns['date'];

		return $new_columns;
	}

	/**
	 * Заполнение кастомных колонок
	 */
	public function fill_admin_columns( $column, $post_id ) {
		switch ( $column ) {
			case 'postal_code':
				$postal_code = get_post_meta( $post_id, self::META_POSTAL_CODE, true );
				echo $postal_code ? esc_html( $postal_code ) : '—';
				break;

			case 'region':
				$region = get_post_meta( $post_id, self::META_REGION, true );
				echo $region ? esc_html( $region ) : '—';
				break;
		}
	}

	/**
	 * Сделать колонки сортируемыми
	 */
	public function sortable_columns( $columns ) {
		$columns['postal_code'] = 'postal_code';
		$columns['region'] = 'region';
		return $columns;
	}

	/**
	 * Добавление noindex мета-тега на страницы CPT
	 */
	public function add_noindex_meta() {
		if ( is_singular( self::POST_TYPE ) || is_post_type_archive( self::POST_TYPE ) ) {
			echo '<meta name="robots" content="noindex, nofollow">' . "\n";
		}
	}

	/**
	 * Интеграция с WooCommerce - добавление городов в список регионов
	 */
	public function woocommerce_states_integration( $states ) {
		// Получаем все города из CPT
		$cities = get_posts( array(
			'post_type'      => self::POST_TYPE,
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'post_status'    => 'publish',
		) );

		if ( ! empty( $cities ) ) {
			$russian_states = array();

			foreach ( $cities as $city ) {
				$postal_code = get_post_meta( $city->ID, self::META_POSTAL_CODE, true );
				$city_title = $city->post_title;

				// Формируем ключ (используем заглавные буквы и заменяем пробелы)
				$key = mb_strtoupper( $city_title, 'UTF-8' );
				$key = str_replace( ' ', '-', $key );

				// Добавляем почтовый индекс в название, если он есть
				$display_title = $city_title;
				if ( $postal_code ) {
					$display_title .= ' (' . $postal_code . ')';
				}

				$russian_states[ $key ] = ' ' . $display_title;
			}

			$states['RU'] = $russian_states;
		}

		return $states;
	}

	/**
	 * Добавление страницы настроек в админку
	 */
	public function add_admin_menu() {
		add_submenu_page(
			'edit.php?post_type=' . self::POST_TYPE,
			'Импорт городов',
			'Импорт городов',
			'manage_options',
			'import-russian-cities',
			array( $this, 'render_import_page' )
		);
	}

	/**
	 * Отображение страницы импорта
	 */
	public function render_import_page() {
		?>
		<div class="wrap">
			<h1>Импорт городов России</h1>
			<p>Нажмите кнопку ниже, чтобы импортировать города из базового списка плагина.</p>
			<p><strong>Внимание:</strong> Импорт создаст записи для всех городов, которых еще нет в базе данных. Существующие города не будут изменены.</p>

			<button type="button" id="import-cities-btn" class="button button-primary">
				Импортировать города
			</button>

			<div id="import-progress" style="display: none; margin-top: 20px;">
				<p>Идет импорт, пожалуйста подождите...</p>
				<div class="progress-bar" style="width: 100%; height: 30px; background: #f1f1f1; border: 1px solid #ccc; border-radius: 3px; overflow: hidden;">
					<div class="progress-bar-fill" style="height: 100%; background: #2271b1; width: 0%; transition: width 0.3s;"></div>
				</div>
			</div>

			<div id="import-result" style="margin-top: 20px;"></div>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('#import-cities-btn').on('click', function() {
				var button = $(this);
				button.prop('disabled', true);
				$('#import-progress').show();
				$('#import-result').html('');

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'import_russian_cities',
						nonce: '<?php echo wp_create_nonce( 'import_russian_cities' ); ?>'
					},
					success: function(response) {
						button.prop('disabled', false);
						$('#import-progress').hide();

						if (response.success) {
							$('#import-result').html(
								'<div class="notice notice-success"><p>' + response.data.message + '</p></div>'
							);
						} else {
							$('#import-result').html(
								'<div class="notice notice-error"><p>' + response.data.message + '</p></div>'
							);
						}
					},
					error: function() {
						button.prop('disabled', false);
						$('#import-progress').hide();
						$('#import-result').html(
							'<div class="notice notice-error"><p>Произошла ошибка при импорте.</p></div>'
						);
					},
					xhr: function() {
						var xhr = new window.XMLHttpRequest();
						return xhr;
					}
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * AJAX обработчик импорта городов
	 */
	public function ajax_import_cities() {
		// Проверка nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'import_russian_cities' ) ) {
			wp_send_json_error( array( 'message' => 'Ошибка безопасности.' ) );
		}

		// Проверка прав
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Недостаточно прав.' ) );
		}

		// Импортируем города
		$result = $this->import_default_cities();

		if ( $result['success'] ) {
			wp_send_json_success( array(
				'message' => sprintf(
					'Импорт завершен! Создано новых городов: %d, Пропущено существующих: %d',
					$result['created'],
					$result['skipped']
				)
			) );
		} else {
			wp_send_json_error( array( 'message' => 'Произошла ошибка при импорте.' ) );
		}
	}

	/**
	 * Импорт городов по умолчанию
	 */
	public function import_default_cities() {
		// Список городов из оригинального плагина
		$cities = $this->get_default_cities_list();

		$created = 0;
		$skipped = 0;

		foreach ( $cities as $city_name => $city_data ) {
			// Проверяем, существует ли уже город с таким названием
			$existing = get_posts( array(
				'post_type'   => self::POST_TYPE,
				'title'       => $city_name,
				'post_status' => 'any',
				'numberposts' => 1,
			) );

			if ( ! empty( $existing ) ) {
				$skipped++;
				continue;
			}

			// Создаем новый город
			$post_id = wp_insert_post( array(
				'post_title'  => $city_name,
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_content' => isset( $city_data['description'] ) ? $city_data['description'] : '',
			) );

			if ( $post_id && ! is_wp_error( $post_id ) ) {
				// Сохраняем мета-данные
				if ( isset( $city_data['postal_code'] ) ) {
					update_post_meta( $post_id, self::META_POSTAL_CODE, $city_data['postal_code'] );
				}

				if ( isset( $city_data['region'] ) ) {
					update_post_meta( $post_id, self::META_REGION, $city_data['region'] );
				}

				$created++;
			}
		}

		return array(
			'success' => true,
			'created' => $created,
			'skipped' => $skipped,
		);
	}

	/**
	 * Получить список городов по умолчанию
	 * Примечание: Почтовые индексы нужно будет добавить вручную или через импорт
	 */
	private function get_default_cities_list() {
		return array(
			'Москва'                 => array( 'postal_code' => '101000', 'region' => 'Москва' ),
			'Санкт-Петербург'        => array( 'postal_code' => '190000', 'region' => 'Санкт-Петербург' ),
			'Абакан'                 => array( 'postal_code' => '655000', 'region' => 'Хакасия респ.' ),
			'Анадырь'                => array( 'postal_code' => '689000', 'region' => 'Чукотский АО' ),
			'Анапа'                  => array( 'postal_code' => '353440', 'region' => 'Краснодарский край' ),
			'Архангельск'            => array( 'postal_code' => '163000', 'region' => 'Архангельская обл.' ),
			'Астрахань'              => array( 'postal_code' => '414000', 'region' => 'Астраханская обл.' ),
			'Байконур'               => array( 'postal_code' => '468320', 'region' => 'Байконур' ),
			'Барнаул'                => array( 'postal_code' => '656000', 'region' => 'Алтайский край' ),
			'Белгород'               => array( 'postal_code' => '308000', 'region' => 'Белгородская обл.' ),
			'Биробиджан'             => array( 'postal_code' => '679000', 'region' => 'Еврейская авт.обл.' ),
			'Благовещенск'           => array( 'postal_code' => '675000', 'region' => 'Амурская обл.' ),
			'Брянск'                 => array( 'postal_code' => '241000', 'region' => 'Брянская обл.' ),
			'Великий Новгород'       => array( 'postal_code' => '173000', 'region' => 'Новгородская обл.' ),
			'Владивосток'            => array( 'postal_code' => '690000', 'region' => 'Приморский край' ),
			'Владикавказ'            => array( 'postal_code' => '362000', 'region' => 'Северная Осетия - Алания респ.' ),
			'Владимир'               => array( 'postal_code' => '600000', 'region' => 'Владимирская обл.' ),
			'Волгоград'              => array( 'postal_code' => '400000', 'region' => 'Волгоградская обл.' ),
			'Вологда'                => array( 'postal_code' => '160000', 'region' => 'Вологодская обл.' ),
			'Воркута'                => array( 'postal_code' => '169900', 'region' => 'Коми респ.' ),
			'Воронеж'                => array( 'postal_code' => '394000', 'region' => 'Воронежская обл.' ),
			'Горно-Алтайск'          => array( 'postal_code' => '649000', 'region' => 'Алтай респ.' ),
			'Грозный'                => array( 'postal_code' => '364000', 'region' => 'Чеченская респ.' ),
			'Дудинка'                => array( 'postal_code' => '647000', 'region' => 'Красноярский край' ),
			'Екатеринбург'           => array( 'postal_code' => '620000', 'region' => 'Свердловская обл.' ),
			'Елизово'                => array( 'postal_code' => '684000', 'region' => 'Камчатский край' ),
			'Иваново'                => array( 'postal_code' => '153000', 'region' => 'Ивановская обл.' ),
			'Ижевск'                 => array( 'postal_code' => '426000', 'region' => 'Удмуртская респ.' ),
			'Иркутск'                => array( 'postal_code' => '664000', 'region' => 'Иркутская обл.' ),
			'Йошкар-Ола'             => array( 'postal_code' => '424000', 'region' => 'Марий Эл респ.' ),
			'Казань'                 => array( 'postal_code' => '420000', 'region' => 'Татарстан респ.' ),
			'Калининград'            => array( 'postal_code' => '236000', 'region' => 'Калининградская обл.' ),
			'Калуга'                 => array( 'postal_code' => '248000', 'region' => 'Калужская обл.' ),
			'Кемерово'               => array( 'postal_code' => '650000', 'region' => 'Кемеровская обл.' ),
			'Киров'                  => array( 'postal_code' => '610000', 'region' => 'Кировская обл.' ),
			'Кострома'               => array( 'postal_code' => '156000', 'region' => 'Костромская обл.' ),
			'Костомукша'             => array( 'postal_code' => '186930', 'region' => 'Карелия респ.' ),
			'Краснодар'              => array( 'postal_code' => '350000', 'region' => 'Краснодарский край' ),
			'Красноярск'             => array( 'postal_code' => '660000', 'region' => 'Красноярский край' ),
			'Курган'                 => array( 'postal_code' => '640000', 'region' => 'Курганская обл.' ),
			'Курск'                  => array( 'postal_code' => '305000', 'region' => 'Курская обл.' ),
			'Кызыл'                  => array( 'postal_code' => '667000', 'region' => 'Тыва респ.' ),
			'Липецк'                 => array( 'postal_code' => '398000', 'region' => 'Липецкая обл.' ),
			'Магадан'                => array( 'postal_code' => '685000', 'region' => 'Магаданская обл.' ),
			'Магнитогорск'           => array( 'postal_code' => '455000', 'region' => 'Челябинская обл.' ),
			'Майкоп'                 => array( 'postal_code' => '385000', 'region' => 'Адыгея респ.' ),
			'Махачкала'              => array( 'postal_code' => '367000', 'region' => 'Дагестан респ.' ),
			'Минеральные Воды'       => array( 'postal_code' => '357200', 'region' => 'Ставропольский край' ),
			'Мирный'                 => array( 'postal_code' => '678170', 'region' => 'Саха (Якутия) респ.' ),
			'Мурманск'               => array( 'postal_code' => '183000', 'region' => 'Мурманская обл.' ),
			'Мытищи'                 => array( 'postal_code' => '141000', 'region' => 'Московская обл.' ),
			'Набережные Челны'       => array( 'postal_code' => '423800', 'region' => 'Татарстан респ.' ),
			'Надым'                  => array( 'postal_code' => '629730', 'region' => 'Ямало-Ненецкий АО' ),
			'Назрань'                => array( 'postal_code' => '386100', 'region' => 'Ингушетия респ.' ),
			'Нальчик'                => array( 'postal_code' => '360000', 'region' => 'Кабардино-Балкарская респ.' ),
			'Нарьян-Мар'             => array( 'postal_code' => '166000', 'region' => 'Ненецкий АО' ),
			'Нижневартовск'          => array( 'postal_code' => '628600', 'region' => 'Ханты-Мансийский АО - Югра' ),
			'Новокузнецк'            => array( 'postal_code' => '654000', 'region' => 'Кемеровская обл.' ),
			'Новороссийск'           => array( 'postal_code' => '353900', 'region' => 'Краснодарский край' ),
			'Новосибирск'            => array( 'postal_code' => '630000', 'region' => 'Новосибирская обл.' ),
			'Нерюнгри'               => array( 'postal_code' => '678960', 'region' => 'Саха (Якутия) респ.' ),
			'Нефтеюганск'            => array( 'postal_code' => '628300', 'region' => 'Ханты-Мансийский АО - Югра' ),
			'Нижний Новгород'        => array( 'postal_code' => '603000', 'region' => 'Нижегородская обл.' ),
			'Новый Уренгой'          => array( 'postal_code' => '629300', 'region' => 'Ямало-Ненецкий АО' ),
			'Норильск'               => array( 'postal_code' => '663300', 'region' => 'Красноярский край' ),
			'Ноябрьск'               => array( 'postal_code' => '629800', 'region' => 'Ямало-Ненецкий АО' ),
			'Омск'                   => array( 'postal_code' => '644000', 'region' => 'Омская обл.' ),
			'Оренбург'               => array( 'postal_code' => '460000', 'region' => 'Оренбургская обл.' ),
			'Орел'                   => array( 'postal_code' => '302000', 'region' => 'Орловская обл.' ),
			'Пенза'                  => array( 'postal_code' => '440000', 'region' => 'Пензенская обл.' ),
			'Пермь'                  => array( 'postal_code' => '614000', 'region' => 'Пермский край' ),
			'Петрозаводск'           => array( 'postal_code' => '185000', 'region' => 'Карелия респ.' ),
			'Петропавловск-Камчатский' => array( 'postal_code' => '683000', 'region' => 'Камчатский край' ),
			'Псков'                  => array( 'postal_code' => '180000', 'region' => 'Псковская обл.' ),
			'Ростов-на-Дону'         => array( 'postal_code' => '344000', 'region' => 'Ростовская обл.' ),
			'Рязань'                 => array( 'postal_code' => '390000', 'region' => 'Рязанская обл.' ),
			'Салехард'               => array( 'postal_code' => '629000', 'region' => 'Ямало-Ненецкий АО' ),
			'Самара'                 => array( 'postal_code' => '443000', 'region' => 'Самарская обл.' ),
			'Саранск'                => array( 'postal_code' => '430000', 'region' => 'Мордовия респ.' ),
			'Саратов'                => array( 'postal_code' => '410000', 'region' => 'Саратовская обл.' ),
			'Севастополь'            => array( 'postal_code' => '299000', 'region' => 'Севастополь' ),
			'Симферополь'            => array( 'postal_code' => '295000', 'region' => 'Крым республика' ),
			'Смоленск'               => array( 'postal_code' => '214000', 'region' => 'Смоленская обл.' ),
			'Сочи'                   => array( 'postal_code' => '354000', 'region' => 'Краснодарский край' ),
			'Ставрополь'             => array( 'postal_code' => '355000', 'region' => 'Ставропольский край' ),
			'Стрежевой'              => array( 'postal_code' => '636780', 'region' => 'Томская обл.' ),
			'Сургут'                 => array( 'postal_code' => '628400', 'region' => 'Ханты-Мансийский АО - Югра' ),
			'Сыктывкар'              => array( 'postal_code' => '167000', 'region' => 'Коми респ.' ),
			'Тамбов'                 => array( 'postal_code' => '392000', 'region' => 'Тамбовская обл.' ),
			'Тверь'                  => array( 'postal_code' => '170000', 'region' => 'Тверская обл.' ),
			'Тольятти'               => array( 'postal_code' => '445000', 'region' => 'Самарская обл.' ),
			'Томск'                  => array( 'postal_code' => '634000', 'region' => 'Томская обл.' ),
			'Тула'                   => array( 'postal_code' => '300000', 'region' => 'Тульская обл.' ),
			'Тында'                  => array( 'postal_code' => '676280', 'region' => 'Амурская обл.' ),
			'Тюмень'                 => array( 'postal_code' => '625000', 'region' => 'Тюменская обл.' ),
			'Улан-Удэ'               => array( 'postal_code' => '670000', 'region' => 'Бурятия респ.' ),
			'Ульяновск'              => array( 'postal_code' => '432000', 'region' => 'Ульяновская обл.' ),
			'Усинск'                 => array( 'postal_code' => '169710', 'region' => 'Коми респ.' ),
			'Уфа'                    => array( 'postal_code' => '450000', 'region' => 'Башкортостан респ.' ),
			'Ухта'                   => array( 'postal_code' => '169300', 'region' => 'Коми респ.' ),
			'Хабаровск'              => array( 'postal_code' => '680000', 'region' => 'Хабаровский край' ),
			'Ханты-Мансийск'         => array( 'postal_code' => '628000', 'region' => 'Ханты-Мансийский АО - Югра' ),
			'Холмск'                 => array( 'postal_code' => '694620', 'region' => 'Сахалинская обл.' ),
			'Чебоксары'              => array( 'postal_code' => '428000', 'region' => 'Чувашия респ.' ),
			'Челябинск'              => array( 'postal_code' => '454000', 'region' => 'Челябинская обл.' ),
			'Череповец'              => array( 'postal_code' => '162600', 'region' => 'Вологодская обл.' ),
			'Черкесск'               => array( 'postal_code' => '369000', 'region' => 'Карачаево-Черкесская респ.' ),
			'Чита'                   => array( 'postal_code' => '672000', 'region' => 'Забайкальский край' ),
			'Элиста'                 => array( 'postal_code' => '358000', 'region' => 'Калмыкия респ.' ),
			'Южно-Сахалинск'         => array( 'postal_code' => '693000', 'region' => 'Сахалинская обл.' ),
			'Якутск'                 => array( 'postal_code' => '677000', 'region' => 'Саха (Якутия) респ.' ),
			'Ярославль'              => array( 'postal_code' => '150000', 'region' => 'Ярославская обл.' ),
		);
	}

	/**
	 * Активация плагина
	 */
	public function activate() {
		// Регистрируем CPT
		$this->register_post_type();

		// Сбрасываем rewrite rules
		flush_rewrite_rules();
	}
}

/**
 * Инициализация плагина
 */
function art_russian_cities_cpt_init() {
	return Art_Russian_Cities_CPT::get_instance();
}

// Запускаем плагин
add_action( 'plugins_loaded', 'art_russian_cities_cpt_init' );

/**
 * Деактивация плагина
 */
register_deactivation_hook( __FILE__, function() {
	flush_rewrite_rules();
} );
