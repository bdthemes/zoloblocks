<?php

namespace Zolo\Blocks;

use Zolo\Traits\SingletonTrait;

// Exit if accessed directly.
if (! defined('ABSPATH')) {
	exit;
}

if (! class_exists(__NAMESPACE__ . '\\ChartsBlock')) {

	/**
	 * Class ChartsBlock
	 *
	 * @since 2.6.0
	 */
	class ChartsBlock {

		use SingletonTrait;

		/**
		 * Constructor
		 *
		 * @since 2.6.0
		 *
		 * @return void
		 */
		public function __construct() {
			add_filter('render_block_zolo/charts', [$this, 'render_charts_block'], 10, 2);
		}

		/**
		 * A chart label, series name or title as plain text.
		 *
		 * Block attributes saved by users without unfiltered_html can still hold
		 * entity-encoded markup such as `&lt;img …&gt;`. It is decoded first so that it is
		 * removed as markup instead of reaching the chart legend and tooltips, which
		 * ApexCharts writes as HTML.
		 *
		 * @param mixed $value Attribute value.
		 * @return string
		 */
		private static function chart_text($value) {
			if (! is_scalar($value)) {
				return '';
			}

			return wp_strip_all_tags(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		}

		/**
		 * A list of chart labels as plain text.
		 *
		 * @param mixed $values Attribute value.
		 * @return string[]
		 */
		private static function chart_text_list($values) {
			return array_values(array_map([__CLASS__, 'chart_text'], is_array($values) ? $values : []));
		}

		/**
		 * A chart value as a number, or null for an empty point.
		 *
		 * Values imported from CSV are saved as strings. They are read the way ApexCharts
		 * reads them (parseFloat: the leading number, so " 40 " is 40), so existing charts
		 * keep their values.
		 *
		 * @param mixed $value Attribute value.
		 * @return int|float|null
		 */
		private static function chart_number($value) {
			if (is_string($value) && preg_match('/^\s*([+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?)/', $value, $match)) {
				$value = $match[1] + 0;
			}

			return (is_int($value) || is_float($value)) && is_finite($value) ? $value : null;
		}

		/**
		 * A list of chart values.
		 *
		 * @param mixed $values Attribute value.
		 * @return array
		 */
		private static function chart_number_list($values) {
			return array_values(array_map([__CLASS__, 'chart_number'], is_array($values) ? $values : []));
		}

		/**
		 * Bar chart series with plain-text names and numeric data.
		 *
		 * @param mixed $series Attribute value.
		 * @return array
		 */
		private static function chart_bar_series($series) {
			$clean = [];

			foreach (is_array($series) ? $series : [] as $item) {
				if (! is_array($item)) {
					continue;
				}

				// The editor saves only a name and the values of each series.
				$clean[] = [
					'name' => self::chart_text($item['name'] ?? ''),
					'data' => self::chart_number_list($item['data'] ?? []),
				];
			}

			return $clean;
		}

		/**
		 * A block attribute as a boolean (1, '1', 'true', 'on' and 'yes' count as true; 0, '0',
		 * 'false', 'off', 'no' and '' as false), or $default for anything else.
		 *
		 * ApexCharts reads some of these options, the toolbar tools, as HTML when they are
		 * strings, so only real booleans may reach it.
		 *
		 * @param mixed $value   Attribute value.
		 * @param bool  $default Value to use instead.
		 * @return bool
		 */
		private static function chart_bool($value, $default) {
			if (is_bool($value)) {
				return $value;
			}

			$bool = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;

			return null === $bool ? $default : $bool;
		}

		/**
		 * A CSS color, or $default.
		 *
		 * Theme palettes can use any CSS color syntax (hex, rgb(), hsl(), var(--…), names), so
		 * the value is checked by its characters rather than its format: none of them can start
		 * markup or end the value.
		 *
		 * @param mixed       $value   Attribute value.
		 * @param string|null $default Value to use instead.
		 * @return string|null
		 */
		private static function chart_color($value, $default = null) {
			return is_string($value) && preg_match('/^[#a-zA-Z0-9(),.%\/ _-]*$/', $value) ? $value : $default;
		}

		/**
		 * A list of colors. An unset or invalid entry stays in its place as null, so the colors
		 * after it keep their series.
		 *
		 * @param mixed $values Attribute value.
		 * @return array
		 */
		private static function chart_color_list($values) {
			return array_values(array_map([__CLASS__, 'chart_color'], is_array($values) ? $values : []));
		}

		/**
		 * A positive number, such as a height or a font size, or $default.
		 *
		 * @param mixed     $value   Attribute value.
		 * @param int|float $default Value to use instead.
		 * @return int|float
		 */
		private static function chart_size($value, $default) {
			$number = self::chart_number($value);

			return null !== $number && $number > 0 ? $number : $default;
		}

		/**
		 * An options object with only the keys of $schema, each checked by its rule.
		 *
		 * A rule is [type, default]. The type is 'bool', 'number', 'color', 'colors' (one color or
		 * a list) or 'text', or a list of the allowed values. An array that is not a rule is a
		 * nested schema. A missing, null or invalid value gets the default, and keys that are not
		 * in the schema are left out.
		 *
		 * @param mixed $value  Attribute value.
		 * @param array $schema Allowed keys and their rules.
		 * @return array
		 */
		private static function chart_clean($value, array $schema) {
			$value = is_array($value) ? $value : [];
			$clean = [];

			foreach ($schema as $key => $rule) {
				$item = $value[$key] ?? null;

				if (! isset($rule[0])) {
					$clean[$key] = self::chart_clean($item, $rule);
					continue;
				}

				list($type, $default) = $rule;

				if (null === $item) {
					$clean[$key] = $default;
				} elseif (is_array($type)) {
					$clean[$key] = in_array($item, $type, true) ? $item : $default;
				} elseif ('bool' === $type) {
					$clean[$key] = self::chart_bool($item, $default);
				} elseif ('number' === $type) {
					$number      = self::chart_number($item);
					$clean[$key] = null === $number ? $default : $number;
				} elseif ('color' === $type) {
					$clean[$key] = self::chart_color($item, $default);
				} elseif ('colors' === $type) {
					$clean[$key] = is_array($item) ? self::chart_color_list($item) : self::chart_color($item, $default);
				} else {
					$clean[$key] = self::chart_text($item);
				}
			}

			return $clean;
		}

		/**
		 * Render charts block
		 *
		 * @since 2.6.0
		 *
		 * @return string
		 */
		public function render_charts_block($block_content, $block) {
			$attrs = $block['attrs'] ?? [];

			// Only the characters of the ids the editor makes, such as "zolo-charts-1a2b3c4d".
			$unique_id     = is_string($attrs['uniqueId'] ?? null) ? preg_replace('/[^A-Za-z0-9_-]/', '', $attrs['uniqueId']) : '';
			$parent_classes = is_array($attrs['parentClasses'] ?? null) ? $attrs['parentClasses'] : [];
			$zolo_id        = is_string($attrs['zoloId'] ?? null) ? $attrs['zoloId'] : '';

			// Extra classes
			$class_str = implode(
				' ',
				array_filter(
					$parent_classes,
					function ($class) {
						return is_scalar($class) && $class;
					}
				)
			);
			$classes   = "zolo-block-charts {$unique_id} {$class_str}";

			// Default Data
			$default_bar_series = [
				[
					'name' => 'label 1',
					'data' => [30, 40, 35, 50, 200, 210, 100, 49, 60, 70, 91, 125],
				],
				[
					'name' => 'label 2',
					'data' => [35, 45, 50, 60, 220, 235, 120, 55, 65, 75, 96, 130],
				],
				[
					'name' => 'label 3',
					'data' => [45, 55, 60, 70, 240, 255, 130, 65, 75, 85, 106, 140],
				],
			];

			$default_bar_labels = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

			$default_pie_series = [44, 55, 13, 43, 22];
			$default_pie_labels = ['Team A', 'Team B', 'Team C', 'Team D', 'Team E'];

			// The keys each options object may have, with their rules and defaults (see chart_clean()).
			$aligns = ['left', 'center', 'right'];

			$title_schema = [
				'text'  => ['text', 'Zolo Block Advanced Chart'],
				'align' => [$aligns, 'left'],
				'style' => [
					'color' => ['color', '#000000'],
				],
			];

			$subtitle_schema = [
				'text'  => ['text', 'Category Names as DataLabels inside bars'],
				'align' => [$aligns, 'center'],
				'style' => [
					'color' => ['color', '#000000'],
				],
			];

			$legend_schema = [
				'position'        => [['top', 'right', 'bottom', 'left'], 'bottom'],
				'horizontalAlign' => [$aligns, 'center'],
				'floating'        => ['bool', false],
				'offsetY'         => ['number', 8],
				'offsetX'         => ['number', 0],
				'labels'          => [
					'colors'          => ['colors', null],
					'useSeriesColors' => ['bool', false],
				],
			];

			$tooltip_schema = [
				'shared'          => ['bool', false],
				'intersect'       => ['bool', false],
				'enabled'         => ['bool', true],
				'followCursor'    => ['bool', false],
				'inverseOrder'    => ['bool', false],
				'hideEmptySeries' => ['bool', true],
				'fillSeriesColor' => ['bool', false],
				'theme'           => [['light', 'dark'], 'light'],
			];

			$grid_lines_schema = [
				'colors'  => ['colors', null],
				'opacity' => ['number', 0.5],
			];

			$grid_schema = [
				'borderColor'     => ['color', '#90A4AE'],
				'strokeDashArray' => ['number', 0],
				'position'        => [['back', 'front'], 'back'],
				'row'             => $grid_lines_schema,
				'column'          => $grid_lines_schema,
				'padding'         => [
					'top'    => ['number', 0],
					'right'  => ['number', 0],
					'bottom' => ['number', 0],
					'left'   => ['number', 0],
				],
			];

			// Build stable chart options for frontend hydration. Each value is checked against
			// what the editor can save, because ApexCharts reads some options as HTML when they
			// are strings (the toolbar tools, for example).
			$chart_options = [
				'chartType'       => in_array($attrs['chartType'] ?? null, ['bar', 'area', 'line', 'pie', 'donut'], true) ? $attrs['chartType'] : 'bar',
				'chartHeight'     => self::chart_size($attrs['chartHeight'] ?? null, 300),
				'chartBackground' => self::chart_color($attrs['chartBackground'] ?? null, '#ffffff'),

				// Raw data series and labels with proper fallback logic
				'barChartData'    => [
					'series'  => self::chart_bar_series($attrs['barChartData']['series'] ?? $default_bar_series),
					'options' => [
						'labels' => self::chart_text_list($attrs['barChartData']['options']['labels'] ?? $default_bar_labels),
					],
				],
				'pieChartData'    => [
					'series' => self::chart_number_list($attrs['pieChartData']['series'] ?? $default_pie_series),
					'labels' => self::chart_text_list($attrs['pieChartData']['labels'] ?? $default_pie_labels),
				],

				// Scalar display attributes
				'showTitle'       => self::chart_bool($attrs['showTitle'] ?? null, false),
				'titleObject'     => self::chart_clean($attrs['titleObject'] ?? null, $title_schema),

				'showSubTitle'    => self::chart_bool($attrs['showSubTitle'] ?? null, false),
				'subTitleObject'  => self::chart_clean($attrs['subTitleObject'] ?? null, $subtitle_schema),

				'showLegend'      => self::chart_bool($attrs['showLegend'] ?? null, true),
				'legendObject'    => self::chart_clean($attrs['legendObject'] ?? null, $legend_schema),

				'showTooltip'     => self::chart_bool($attrs['showTooltip'] ?? null, true),
				'tooltipObject'   => self::chart_clean($attrs['tooltipObject'] ?? null, $tooltip_schema),

				'showGrid'        => self::chart_bool($attrs['showGrid'] ?? null, true),
				'showGridY'       => self::chart_bool($attrs['showGridY'] ?? null, false),
				'showGridX'       => self::chart_bool($attrs['showGridX'] ?? null, true),
				'gridObject'      => self::chart_clean($attrs['gridObject'] ?? null, $grid_schema),

				'showDropshadow'  => self::chart_bool($attrs['showDropshadow'] ?? null, false),
				'pieChartColor'   => self::chart_color_list($attrs['pieChartColor'] ?? []),
				'xAxisColor'      => self::chart_color($attrs['xAxisColor'] ?? null, '#000000'),
				'xAxisFontSize'   => self::chart_size($attrs['xAxisFontSize'] ?? null, 12),
				'yAxisColor'      => self::chart_color($attrs['yAxisColor'] ?? null, '#000000'),
				'yAxisFontSize'   => self::chart_size($attrs['yAxisFontSize'] ?? null, 12),

				'showToolbar'     => self::chart_bool($attrs['showToolbar'] ?? null, false),
				'showDownload'    => self::chart_bool($attrs['showDownload'] ?? null, true),
				'showSelection'   => self::chart_bool($attrs['showSelection'] ?? null, true),
				'showZoom'        => self::chart_bool($attrs['showZoom'] ?? null, true),
				'showZoomIn'      => self::chart_bool($attrs['showZoomIn'] ?? null, true),
				'showZoomOut'     => self::chart_bool($attrs['showZoomOut'] ?? null, true),
				'showPanel'       => self::chart_bool($attrs['showPanel'] ?? null, true),
				'showReset'       => self::chart_bool($attrs['showReset'] ?? null, true),

				'uniqueId'        => $unique_id,
			];

			ob_start();
?>
			<div class="<?php echo esc_attr($classes); ?>" <?php echo ! empty($zolo_id) ? ' id="' . esc_attr($zolo_id) . '"' : ''; ?> data-options='<?php echo esc_attr(wp_json_encode($chart_options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>'>
			</div>
<?php
			return ob_get_clean();
		}
	}
}
