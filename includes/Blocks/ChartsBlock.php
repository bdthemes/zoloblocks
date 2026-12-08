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

				$item['name'] = self::chart_text($item['name'] ?? '');
				$item['data'] = self::chart_number_list($item['data'] ?? []);
				$clean[]      = $item;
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

			$unique_id      = $attrs['uniqueId'] ?? '';
			$parent_classes = $attrs['parentClasses'] ?? [];
			$zolo_id        = $attrs['zoloId'] ?? '';

			// Extra classes
			$class_str = ! empty($parent_classes) ? implode(' ', array_filter($parent_classes)) : '';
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

			// Title Object defaults
			$title_defaults = [
				'text'  => 'Zolo Block Advanced Chart',
				'align' => 'left',
				'style' => [
					'color' => '#000000',
				],
			];

			// Subtitle Object defaults
			$subtitle_defaults = [
				'text'  => 'Category Names as DataLabels inside bars',
				'align' => 'center',
				'style' => [
					'color' => '#000000',
				],
			];

			// Legend Object defaults
			$legend_defaults = [
				'position'        => 'bottom',
				'horizontalAlign' => 'center',
				'floating'        => false,
				'offsetY'         => 8,
				'offsetX'         => 0,
				'labels'          => [
					'colors'          => null,
					'useSeriesColors' => false,
				],
			];

			// Tooltip Object defaults
			$tooltip_defaults = [
				'shared'          => false,
				'intersect'       => false,
				'enabled'         => true,
				'followCursor'    => false,
				'inverseOrder'    => false,
				'hideEmptySeries' => true,
				'fillSeriesColor' => false,
				'theme'           => 'light',
			];

			// Grid Object defaults
			$grid_defaults = [
				'borderColor'     => '#90A4AE',
				'strokeDashArray' => 0,
				'position'        => 'back',
				'row'             => [
					'colors'  => null,
					'opacity' => 0.5,
				],
				'column'          => [
					'colors'  => null,
					'opacity' => 0.5,
				],
				'padding'         => [
					'top'    => 0,
					'right'  => 0,
					'bottom' => 0,
					'left'   => 0,
				],
			];

			// Build stable chart options for frontend hydration
			$chart_options = [
				'chartType'       => $attrs['chartType'] ?? 'bar',
				'chartHeight'     => $attrs['chartHeight'] ?? 300,
				'chartBackground' => $attrs['chartBackground'] ?? '#ffffff',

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
				'showTitle'       => $attrs['showTitle'] ?? false,
				'titleObject'     => array_replace_recursive($title_defaults, (array) ($attrs['titleObject'] ?? [])),

				'showSubTitle'    => $attrs['showSubTitle'] ?? false,
				'subTitleObject'  => array_replace_recursive($subtitle_defaults, (array) ($attrs['subTitleObject'] ?? [])),

				'showLegend'      => $attrs['showLegend'] ?? true,
				'legendObject'    => array_replace_recursive($legend_defaults, (array) ($attrs['legendObject'] ?? [])),

				'showTooltip'     => $attrs['showTooltip'] ?? true,
				'tooltipObject'   => array_replace_recursive($tooltip_defaults, (array) ($attrs['tooltipObject'] ?? [])),

				'showGrid'        => $attrs['showGrid'] ?? true,
				'showGridY'       => $attrs['showGridY'] ?? false,
				'showGridX'       => $attrs['showGridX'] ?? true,
				'gridObject'      => array_replace_recursive($grid_defaults, (array) ($attrs['gridObject'] ?? [])),

				'showDropshadow'  => $attrs['showDropshadow'] ?? false,
				'pieChartColor'   => $attrs['pieChartColor'] ?? [],
				'xAxisColor'      => $attrs['xAxisColor'] ?? '#000000',
				'xAxisFontSize'   => $attrs['xAxisFontSize'] ?? 12,
				'yAxisColor'      => $attrs['yAxisColor'] ?? '#000000',
				'yAxisFontSize'   => $attrs['yAxisFontSize'] ?? 12,

				'showToolbar'     => $attrs['showToolbar'] ?? false,
				'showDownload'    => $attrs['showDownload'] ?? true,
				'showSelection'   => $attrs['showSelection'] ?? true,
				'showZoom'        => $attrs['showZoom'] ?? true,
				'showZoomIn'      => $attrs['showZoomIn'] ?? true,
				'showZoomOut'     => $attrs['showZoomOut'] ?? true,
				'showPanel'       => $attrs['showPanel'] ?? true,
				'showReset'       => $attrs['showReset'] ?? true,

				'uniqueId'        => $unique_id,
			];

			$chart_options['titleObject']['text']    = self::chart_text($chart_options['titleObject']['text'] ?? '');
			$chart_options['subTitleObject']['text'] = self::chart_text($chart_options['subTitleObject']['text'] ?? '');

			ob_start();
?>
			<div class="<?php echo esc_attr($classes); ?>" <?php echo ! empty($zolo_id) ? ' id="' . esc_attr($zolo_id) . '"' : ''; ?> data-options='<?php echo esc_attr(wp_json_encode($chart_options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>'>
			</div>
<?php
			return ob_get_clean();
		}
	}
}
