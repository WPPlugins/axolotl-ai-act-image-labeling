<?php
/**
 * One menu entry "Axolotl" for all plugins of the Axolotl suite.
 *
 * Every plugin of the suite brings its own copy of this class. The copies agree through the filter
 * "axolotl_suite_menu_pages": the first one collects all entries, the others find nothing left to do.
 * The plugins register their screens as usual. Only when WordPress draws the menu are their entries
 * collected below "Axolotl". Addresses, capabilities and hook suffixes therefore stay as they are.
 *
 * @package axolotl-ai-act-image-labeling
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared menu entry.
 */
final class MVAIK_Suite_Menu {

	const ID = 'toplevel_page_axolotl-suite';

	/**
	 * Key of the entry. With a question mark, because WordPress otherwise looks for the open entry
	 * again after the filter "parent_file" and returns to "Settings" or "Plugins".
	 */
	const SLUG = 'admin.php?axolotl-suite';

	/**
	 * Screens of this plugin.
	 *
	 * @var string[]
	 */
	private static $pages = array();

	/**
	 * Address of the open entry, empty outside the suite.
	 *
	 * @var string
	 */
	private static $current = '';

	/**
	 * Values WordPress goes on with after the menu, for example to show "Settings saved.".
	 *
	 * @var array
	 */
	private static $before = array();

	/**
	 * Adds the screen of a plugin.
	 *
	 * @param string $page Page slug as given to add_menu_page(), add_options_page() or add_plugins_page().
	 */
	public static function add( $page ) {
		if ( ! self::$pages ) {
			add_filter( 'parent_file', array( __CLASS__, 'collect' ), 9999 );
			add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ), 9999 );
			add_action( 'adminmenu', array( __CLASS__, 'restore' ), 1 );
			add_filter( 'axolotl_suite_menu_pages', array( __CLASS__, 'pages' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared by all plugins of the suite.
		}
		self::$pages[ (string) $page ] = (string) $page;
	}

	/**
	 * Adds the screens of this plugin to the shared list.
	 *
	 * @param string[] $pages Page slugs.
	 * @return string[]
	 */
	public static function pages( $pages ) {
		return (array) $pages + self::$pages;
	}

	/**
	 * Icon as an SVG data URI, 20 x 20 px. Single quotes inside keep WordPress from recolouring it.
	 *
	 * @return string
	 */
	public static function icon() {
		return 'light' === get_user_option( 'admin_color' )
			? 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0naHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmcnIHZpZXdCb3g9JzAgMCAyMCAyMCcgd2lkdGg9JzIwJyBoZWlnaHQ9JzIwJz48bWFzayBpZD0nbSc+PHJlY3Qgd2lkdGg9JzIwJyBoZWlnaHQ9JzIwJyBmaWxsPScjMDAwJy8+PGcgdHJhbnNmb3JtPSd0cmFuc2xhdGUoMTAgMTApIHNjYWxlKDEpIHRyYW5zbGF0ZSgtMTAgLTEwKSc+PGcgc3Ryb2tlPScjZmZmJyBzdHJva2Utd2lkdGg9JzIuNScgc3Ryb2tlLWxpbmVjYXA9J3JvdW5kJyBzdHJva2UtbGluZWpvaW49J3JvdW5kJyBmaWxsPSdub25lJz48cGF0aCBkPSdNNyA5LjRRNC43IDcgNC4xIDMuMScvPjxwYXRoIGQ9J001IDExUTIuNiAxMCAxLjQgNy41Jy8+PHBhdGggZD0nTTQuNCAxMy44UTIuNCAxMy44IDEuMyAxMi40Jy8+PGcgdHJhbnNmb3JtPSd0cmFuc2xhdGUoMjAgMCkgc2NhbGUoLTEgMSknPjxwYXRoIGQ9J003IDkuNFE0LjcgNyA0LjEgMy4xJy8+PHBhdGggZD0nTTUgMTFRMi42IDEwIDEuNCA3LjUnLz48cGF0aCBkPSdNNC40IDEzLjhRMi40IDEzLjggMS4zIDEyLjQnLz48L2c+PC9nPjxwYXRoIGQ9J00xMCA2LjhDMTQuNiA2LjggMTcuMiA5LjQgMTcuMiAxMi42QzE3LjIgMTYgMTQuMiAxOCAxMCAxOEM1LjggMTggMi44IDE2IDIuOCAxMi42QzIuOCA5LjQgNS40IDYuOCAxMCA2LjhaJyBmaWxsPScjZmZmJy8+PC9nPjxnIGZpbGw9JyMwMDAnPjxjaXJjbGUgY3g9JzcnIGN5PScxMicgcj0nMS4zNScvPjxjaXJjbGUgY3g9JzEzJyBjeT0nMTInIHI9JzEuMzUnLz48L2c+PGcgc3Ryb2tlPScjMDAwJyBzdHJva2Utd2lkdGg9JzEnIHN0cm9rZS1saW5lY2FwPSdyb3VuZCcgc3Ryb2tlLWxpbmVqb2luPSdyb3VuZCcgZmlsbD0nbm9uZSc+PHBhdGggZD0nTTguNyAxNC40UTEwIDE1LjcwMDAwMDAwMDAwMDAwMSAxMS4zIDE0LjQnLz48L2c+PC9tYXNrPjxyZWN0IHdpZHRoPScyMCcgaGVpZ2h0PScyMCcgZmlsbD0nIzNjNDM0YScgbWFzaz0ndXJsKCNtKScvPjwvc3ZnPg=='
			: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0naHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmcnIHZpZXdCb3g9JzAgMCAyMCAyMCcgd2lkdGg9JzIwJyBoZWlnaHQ9JzIwJz48bWFzayBpZD0nbSc+PHJlY3Qgd2lkdGg9JzIwJyBoZWlnaHQ9JzIwJyBmaWxsPScjMDAwJy8+PGcgdHJhbnNmb3JtPSd0cmFuc2xhdGUoMTAgMTApIHNjYWxlKDEpIHRyYW5zbGF0ZSgtMTAgLTEwKSc+PGcgc3Ryb2tlPScjZmZmJyBzdHJva2Utd2lkdGg9JzIuNScgc3Ryb2tlLWxpbmVjYXA9J3JvdW5kJyBzdHJva2UtbGluZWpvaW49J3JvdW5kJyBmaWxsPSdub25lJz48cGF0aCBkPSdNNyA5LjRRNC43IDcgNC4xIDMuMScvPjxwYXRoIGQ9J001IDExUTIuNiAxMCAxLjQgNy41Jy8+PHBhdGggZD0nTTQuNCAxMy44UTIuNCAxMy44IDEuMyAxMi40Jy8+PGcgdHJhbnNmb3JtPSd0cmFuc2xhdGUoMjAgMCkgc2NhbGUoLTEgMSknPjxwYXRoIGQ9J003IDkuNFE0LjcgNyA0LjEgMy4xJy8+PHBhdGggZD0nTTUgMTFRMi42IDEwIDEuNCA3LjUnLz48cGF0aCBkPSdNNC40IDEzLjhRMi40IDEzLjggMS4zIDEyLjQnLz48L2c+PC9nPjxwYXRoIGQ9J00xMCA2LjhDMTQuNiA2LjggMTcuMiA5LjQgMTcuMiAxMi42QzE3LjIgMTYgMTQuMiAxOCAxMCAxOEM1LjggMTggMi44IDE2IDIuOCAxMi42QzIuOCA5LjQgNS40IDYuOCAxMCA2LjhaJyBmaWxsPScjZmZmJy8+PC9nPjxnIGZpbGw9JyMwMDAnPjxjaXJjbGUgY3g9JzcnIGN5PScxMicgcj0nMS4zNScvPjxjaXJjbGUgY3g9JzEzJyBjeT0nMTInIHI9JzEuMzUnLz48L2c+PGcgc3Ryb2tlPScjMDAwJyBzdHJva2Utd2lkdGg9JzEnIHN0cm9rZS1saW5lY2FwPSdyb3VuZCcgc3Ryb2tlLWxpbmVqb2luPSdyb3VuZCcgZmlsbD0nbm9uZSc+PHBhdGggZD0nTTguNyAxNC40UTEwIDE1LjcwMDAwMDAwMDAwMDAwMSAxMS4zIDE0LjQnLz48L2c+PC9tYXNrPjxyZWN0IHdpZHRoPScyMCcgaGVpZ2h0PScyMCcgZmlsbD0nI2ZmZicgbWFzaz0ndXJsKCNtKScvPjwvc3ZnPg==';
	}

	/**
	 * Moves the entries right before the menu is drawn. WordPress has checked all capabilities by then.
	 *
	 * @param string $parent_file Open menu entry.
	 * @return string
	 */
	public static function collect( $parent_file ) {
		global $menu, $submenu, $plugin_page, $submenu_file, $self;
		if ( ! is_array( $menu ) || ! is_array( $submenu ) ) {
			return $parent_file;
		}
		/**
		 * Filters the screens below "Axolotl".
		 *
		 * @param string[] $pages Page slugs, key and value are the same.
		 */
		$pages  = apply_filters( 'axolotl_suite_menu_pages', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared by all plugins of the suite.
		$groups = array();
		foreach ( $menu as $key => $item ) {
			if ( ! isset( $item[2], $pages[ $item[2] ] ) ) {
				continue;
			}
			$page  = $item[2];
			$group = array( array( $item[0], $item[1], 'admin.php?page=' . $page, isset( $item[3] ) ? $item[3] : '' ) );
			if ( $plugin_page === $page || $parent_file === $page || ( $plugin_page && 0 === strpos( $plugin_page, $page . '-' ) ) ) {
				self::$current = $group[0][2];
			}
			foreach ( isset( $submenu[ $page ] ) ? $submenu[ $page ] : array() as $sub ) {
				// Tabs of the screen are reachable on the screen itself.
				if ( $sub[2] === $page || 0 === strpos( $sub[2], $page . '-' ) || 0 === strpos( $sub[2], 'admin.php?page=' . $page . '&' ) ) {
					continue;
				}
				$file = false === strpos( $sub[2], '.php' ) ? 'admin.php?page=' . $sub[2] : $sub[2];
				if ( $plugin_page === $sub[2] || ( ! $plugin_page && $submenu_file === $sub[2] ) ) {
					self::$current = $file;
				}
				$group[] = array( '&ndash; ' . $sub[0], $sub[1], $file, isset( $sub[3] ) ? $sub[3] : '' );
			}
			// Only a sub page is allowed, for example the requests: the plugin entry leads there.
			if ( ! current_user_can( $item[1] ) ) {
				array_shift( $group );
				if ( ! $group ) {
					continue;
				}
				$group[0][0] = $item[0];
			}
			$groups[ self::sort_key( $item[0] ) . ' ' . $page ] = $group;
			unset( $menu[ $key ], $submenu[ $page ] );
		}
		$last = array();
		foreach ( array( 'options-general.php', 'plugins.php' ) as $parent ) {
			foreach ( isset( $submenu[ $parent ] ) ? $submenu[ $parent ] : array() as $key => $sub ) {
				$licences = 'axolotl-licences' === $sub[2];
				if ( ! $licences && ! isset( $pages[ $sub[2] ] ) ) {
					continue;
				}
				$page   = $sub[2];
				$sub[2] = $parent . '?page=' . $page;
				if ( $plugin_page === $page ) {
					self::$current = $sub[2];
				}
				if ( $licences ) {
					$last[] = $sub;
				} else {
					$groups[ self::sort_key( $sub[0] ) . ' ' . $page ] = array( $sub );
				}
				unset( $submenu[ $parent ][ $key ] );
			}
		}
		if ( ! $groups && ! $last ) {
			return $parent_file;
		}
		ksort( $groups, SORT_STRING );
		$groups[] = $last;
		$entries  = call_user_func_array( 'array_merge', array_values( $groups ) );

		$count = 0;
		foreach ( $entries as $entry ) {
			if ( preg_match( '/awaiting-mod.*?>([\d.,\s]+)</', $entry[0], $match ) ) {
				$count += (int) preg_replace( '/\D/', '', $match[1] );
			}
		}
		$badge = $count ? ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . esc_html( number_format_i18n( $count ) ) . '</span></span>' : '';
		$entry = array( 'Axolotl' . $badge, $entries[0][1], self::SLUG, 'Axolotl', 'menu-top ' . self::ID, self::ID, self::icon() );

		// Right below the dashboard, or first if there is none.
		$sorted = array();
		$done   = false;
		foreach ( $menu as $item ) {
			$sorted[] = $item;
			if ( ! $done && isset( $item[2] ) && 'index.php' === $item[2] ) {
				$sorted[] = $entry;
				$done     = true;
			}
		}
		if ( ! $done ) {
			array_unshift( $sorted, $entry );
		}
		$menu                  = $sorted; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Moves only entries of this suite.
		$submenu[ self::SLUG ] = $entries; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Adds only entries of this suite.
		if ( ! self::$current ) {
			return $parent_file;
		}
		self::$before = array( $parent_file, $submenu_file, $self );
		$self         = self::SLUG; // Otherwise "Settings" or "Plugins" would open as well.
		return self::SLUG;
	}

	/**
	 * Restores the open screen once the menu is drawn.
	 */
	public static function restore() {
		global $parent_file, $submenu_file, $self;
		if ( self::$before ) {
			list( $parent_file, $submenu_file, $self ) = self::$before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the original values.
			self::$before                              = array();
		}
	}

	/**
	 * Marks the open entry.
	 *
	 * @param string|null $file Open submenu entry.
	 * @return string|null
	 */
	public static function submenu_file( $file ) {
		return self::$current ? self::$current : $file;
	}

	/**
	 * Label without counter, for the alphabetical order.
	 *
	 * @param string $label Label.
	 * @return string
	 */
	private static function sort_key( $label ) {
		return strtolower( remove_accents( trim( preg_replace( '/<span.*$/s', '', $label ) ) ) );
	}
}
