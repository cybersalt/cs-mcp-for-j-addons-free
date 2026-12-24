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

final class CreateModuleTool extends SmilepackToolBase
{
	public function getName(): string { return 'create_smilepack_module'; }

	public function getDescription(): string
	{
		return 'Makes a new Smile Pack module with checked settings: a gallery, accordion, map, PayPal button or video. It is unpublished unless you say so, and on all pages; MCP4J\'s update_module changes its pages, dates and access. Settings left out get Smile Pack\'s defaults. '
			. 'A paypal module needs item_name and amount in settings and starts in test mode; test_mode false asks for confirmation. A video module needs video. Pictures, panels and markers are added afterwards.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'type'       => ['type' => 'string', 'enum' => array_keys(self::$spTypes)],
			'title'      => ['type' => 'string', 'description' => 'The title of the module.'],
			'position'   => ['type' => 'string', 'description' => 'Template position (list_module_positions). Without one it shows only where an article loads it.'],
			'show_title' => ['type' => 'boolean', 'description' => 'Show the title on the page. Default true.'],
			'published'  => ['type' => 'boolean', 'description' => 'Default false. true needs the Edit State permission.'],
			'settings'   => $this->spSettingsSchema(),
			'confirm'    => $this->spConfirmSchema('what a PayPal button without test mode does'),
		], ['type', 'title']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->spRequire($actor, 'com_modules', 'core.create');
		if (isset($arguments['confirm'])) {
			$this->spBool($arguments['confirm'], 'confirm');
		}
		$type      = $this->spEnum($arguments['type'], 'type', array_keys(self::$spTypes));
		$published = isset($arguments['published']) && $this->spBool($arguments['published'], 'published');
		if ($published) {
			$this->spRequireState($actor);
		}
		$row = [
			'title'     => $this->spTitle($arguments['title']),
			'module'    => self::$spTypes[$type],
			'position'  => $this->spPosition($arguments['position'] ?? ''),
			'showtitle' => !isset($arguments['show_title']) || $this->spBool($arguments['show_title'], 'show_title') ? 1 : 0,
			'published' => $published ? 1 : 0,
			'access'    => (int) \Joomla\CMS\Factory::getApplication()->get('access', 1),
			'language'  => '*',
			'client_id' => 0,
			'params'    => $this->spDefaults($type),
		];
		$settings = $arguments['settings'] ?? [];
		$fields   = $this->spFreeFields($type);
		$this->spApplyFields($settings, $fields, $row['params'], 'settings', $this->spProHint());
		foreach (['paypal' => ['item_name', 'amount'], 'video' => ['video']][$type] ?? [] as $needed) {
			if (!isset($settings[$needed])) {
				$this->spBad("A $type module needs settings.$needed: " . $fields[$needed][3]);
			}
		}
		if (($this->spTypeStates()[$type] ?? null) === null) {
			$this->spBad('The module type ' . self::$spTypes[$type] . ' is not installed on this site. Reinstalling Smile Pack brings it back.');
		}
		if ($type === 'paypal') {
			$this->spAskLive($arguments, [], $row['params'], 'the new module ' . $this->spShow($row['title']));
		}
		$want = $this->spReadFields($fields, $row['params']);
		$row  = $this->spStore($row);

		return ToolResult::json(array_filter([
			'ok'        => $this->spChanged($want, $now = $this->spReadFields($fields, $row['params'])) === [],
			'id'        => $row['id'],
			'title'     => $row['title'],
			'type'      => $type,
			'state'     => self::$spStates[(int) $row['published']],
			'position'  => $row['position'],
			'pages'     => $this->spPages($row['id']),
			'settings'  => $now,
			'not_saved' => array_keys($this->spChanged($want, $now)),
		], static fn ($v) => $v !== []) + $this->spAdvice($row, $this->spNoEffect($settings, $fields, $row['params'])));
	}

	public function getSettingsArguments(): array { return ['settings']; }
}
