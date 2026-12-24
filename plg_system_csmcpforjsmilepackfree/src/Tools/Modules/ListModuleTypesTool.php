<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Modules;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class ListModuleTypesTool extends SmilepackToolBase
{
	public function getName(): string { return 'list_smilepack_module_types'; }

	public function getDescription(): string
	{
		return 'Lists the module types of Smile Pack (gallery, accordion, map, paypal, video). With "type" it names every setting of that type that both editions have, with what each takes and its default, for create_smilepack_module and update_smilepack_module.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'type' => ['type' => 'string', 'enum' => array_keys(self::$spTypes), 'description' => 'One type, for its settings.'],
		]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$about = [
			'gallery'   => 'Pictures in a grid.',
			'accordion' => 'Panels that open and close: title and text.',
			'map'       => 'A map from OpenStreetMap, Google Maps or Bing Maps with a marker.',
			'paypal'    => 'A PayPal button for one product or donation.',
			'video'     => 'A video from YouTube, Vimeo, Facebook, Dailymotion or a file on this site.',
		];
		if (isset($arguments['type'])) {
			$type = $this->spEnum($arguments['type'], 'type', array_keys(self::$spTypes));

			return ToolResult::json(array_filter([
				'type'       => $type,
				'about'      => $about[$type],
				'enabled'    => $this->spTypeStates()[$type] === true,
				'settings'   => $this->spDescribeFields($this->spFreeFields($type), $this->spDefaults($type)),
				'per_device' => 'A setting with per_device can differ on a tablet or mobile: {"gap": "20px", "mobile": {"gap": "5px"}}; "inherit" goes back to the larger device.',
				'content'    => [
					'gallery'   => 'Pictures: add_smilepack_gallery_images.',
					'accordion' => 'Panels: add_smilepack_accordion_items.',
					'map'       => 'The marker: add_smilepack_map_marker.',
				][$type] ?? null,
				'pro'        => $this->spIsPro() ? 'list_smilepack_pro_settings of MCP for Smile Pack Pro names the settings only Pro has.' : [
					'gallery'   => 'Only Pro has masonry, justified and slideshow layouts, lightbox, order, picture tags, watermark and more than 8 pictures.',
					'accordion' => 'Only Pro has FAQ data for search engines, together with Google Structured Data Pro.',
					'map'       => 'Only Pro has map kinds, scale, info windows, a marker picture of your own, more than one marker and markers from custom fields.',
					'paypal'    => 'Only Pro has subscriptions, shipping, tax, a redirect after payment and a choice of payment methods.',
					'video'     => 'Only Pro has the player options of YouTube, Vimeo, Facebook and Dailymotion, and cover pictures.',
				][$type],
			], static fn ($v) => $v !== null));
		}
		$out = [];
		foreach ($this->spTypeStates() as $type => $on) {
			$out[$type] = ['about' => $about[$type], 'module' => self::$spTypes[$type], 'enabled' => $on === true];
		}

		return ToolResult::json(['types' => $out]);
	}
}
