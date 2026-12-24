<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Info;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class ListSmartTagsTool extends SmilepackToolBase
{
	public function getName(): string { return 'list_smilepack_smart_tags'; }

	public function getDescription(): string
	{
		return 'Lists the smart tags the free edition of Smile Pack fills in, such as {sp site.name} or {sp date}, each with what it gives. They work in Smile Pack modules, in other modules and in articles. The ones under "everyone" may be used by any account, written exactly as listed, and with text filters on not inside an HTML tag; the others, and any other text in curly braces, need a Super User when they are saved with these tools. Reading the list needs access to Smile Pack.';
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([]);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$everyone = $super = [];
		foreach (\SmilePack\SmartTags::getSmartTags() as $group => $tags) {
			foreach ($tags as $tag => $info) {
				if ($this->spIsProTag((string) $tag)) {
					continue;
				}
				$about = trim(strip_tags((string) ($info['label'] ?? '')));
				if (in_array($tag, self::$spSafeTags, true)) {
					$everyone["{sp $tag}"] = $about;
				} else {
					$super["{sp $tag}"] = $about;
				}
			}
		}

		return ToolResult::json([
			'everyone'    => $everyone,
			'super_users' => $super,
			'about'       => 'In capitals is what you fill in. Dates take a format: {sp date --format=Y-m-d}. The tags post, cookie, crawler, geo, acymailing, user.field and article.field are for Smile Pack Pro.',
		]);
	}

	protected function spGate(User $actor): void { $this->spRequire($actor, 'com_smilepack'); }
}
