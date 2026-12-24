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

final class UpdateModuleTool extends SmilepackToolBase
{
	public function getName(): string { return 'update_smilepack_module'; }

	public function getDescription(): string
	{
		return 'Changes settings of a Smile Pack module, and its title or position. Only what you send changes. Its state, pages, dates and access are changed with MCP4J\'s update_module. Taking a PayPal button out of test mode asks for confirmation.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'title'      => ['type' => 'string'],
			'position'   => ['type' => 'string', 'description' => 'Template position (list_module_positions).'],
			'show_title' => ['type' => 'boolean', 'description' => 'Show the title on the page.'],
			'settings'   => $this->spSettingsSchema(),
			'confirm'    => $this->spConfirmSchema('what taking a PayPal button out of test mode does'),
		], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row = $this->spModule($arguments['id'], 'core.edit');
		if (isset($arguments['confirm'])) {
			$this->spBool($arguments['confirm'], 'confirm');
		}
		if (array_diff_key($arguments, ['id' => 1, 'confirm' => 1]) === []) {
			$this->spBad('Say what to change: title, position, show_title or settings.');
		}
		$type   = $this->spTypeOf($row);
		$fields = $this->spFreeFields($type);
		$own    = fn (array $row): array => ['title' => $row['title'], 'position' => $row['position'], 'show_title' => (int) $row['showtitle'] === 1];
		$before = $own($row) + $this->spReadFields($fields, $row['params']);
		$params = $row['params'] === [] ? $this->spDefaults($type) : $row['params'];
		$sent   = $arguments['settings'] ?? [];
		$this->spApplyFields($sent, $fields, $params, 'settings', $this->spProHint());
		if (isset($arguments['title'])) {
			$row['title'] = $this->spTitle($arguments['title']);
		}
		if (isset($arguments['position'])) {
			$row['position'] = $this->spPosition($arguments['position']);
		}
		if (isset($arguments['show_title'])) {
			$row['showtitle'] = $this->spBool($arguments['show_title'], 'show_title') ? 1 : 0;
		}
		if ($type === 'paypal') {
			$this->spAskLive($arguments, $row['params'], $params, $this->spName($row));
		}
		if ($type === 'gallery' && $this->spRawItems($type, $params) !== [] && $this->spLoose($params['thumbnail_size'] ?? '') . 'x' . $this->spLoose($params['thumbnail_height'] ?? '') !== $this->spLoose($row['params']['thumbnail_size'] ?? '') . 'x' . $this->spLoose($row['params']['thumbnail_height'] ?? '')) {
			$this->spNeedsPictures();
		}
		$row['params'] = $params;
		$want = $own($row) + $this->spReadFields($fields, $params);
		$row  = $this->spStore($row);
		$now  = $own($row) + $this->spReadFields($fields, $row['params']);
		$more = $this->spNoEffect($sent, $fields, $row['params']);
		if ($type === 'gallery' && (int) $row['access'] !== 1 && array_intersect(array_keys($sent), ['thumbnail_width', 'thumbnail_height']) !== [] && $this->spRawItems($type, $row['params']) !== []) {
			$more[] = 'Smile Pack makes the small pictures again only for modules with access level Public. The ones of this module stay as they were until each is added again.';
		}

		return ToolResult::json(array_filter([
			'ok'        => $this->spChanged($want, $now) === [],
			'id'        => $row['id'],
			'changed'   => $this->spChanged($before, $now) ?: new \stdClass(),
			'not_saved' => array_keys($this->spChanged($want, $now)),
		], static fn ($v) => $v !== []) + $this->spAdvice($row, $more));
	}

	public function getSettingsArguments(): array { return ['settings']; }
}
