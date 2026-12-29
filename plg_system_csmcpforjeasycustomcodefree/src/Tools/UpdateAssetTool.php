<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class UpdateAssetTool extends EasycustomcodeToolBase
{
	public function getName(): string { return 'update_easycustomcode_asset'; }

	public function getDescription(): string
	{
		return 'Change the title, code, type or position of an asset. What you leave out stays as it is, page rules too. A new code replaces the whole old one, and old versions are not kept, so read it first with get_easycustomcode_asset. Asks for a yes when stored code is replaced or when something changes on the site, and says what. Another type needs its code in the same call.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'id'            => ['type' => 'integer', 'minimum' => 1],
			'title'         => ['type' => 'string', 'maxLength' => 255],
			'type'          => ['type' => 'string', 'enum' => array_keys(self::POSITIONS)],
			'position'      => ['type' => 'string', 'enum' => ['head', 'footer', 'after_body', 'before_body'], 'description' => 'css, url_css: head. js, url_js: footer or head. html: head, after_body or before_body.'],
		] + $this->ecCodeProperties() + [
			'expected_hash' => ['type' => 'string', 'description' => 'The hash of the code you read. When the stored code has another one, somebody changed it and the call is refused.'],
			'confirm'       => ['type' => 'boolean', 'default' => false],
		], ['id']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$before = $this->ecRows();
		$old    = $this->ecRow($before, $this->ecId($arguments));
		$hash   = $this->ecLine($arguments, 'expected_hash', 64);
		if ($hash !== null && $hash !== $this->ecHash($old['code'])) {
			throw $this->ecBad('expected_hash does not fit the stored code, whose hash is ' . $this->ecHash($old['code']) . '. It was changed after you read it, or the hash is another one. Read the asset again.');
		}
		$type  = $this->ecChoice($arguments, 'type', array_keys(self::POSITIONS)) ?? $old['type'];
		if (!isset(self::POSITIONS[$type])) {
			throw $this->ecBad('This asset has a type these tools do not know.');
		}
		$code  = $this->ecCodeArgument($arguments, $type);
		$place = $this->ecChoice($arguments, 'position', self::POSITIONS[$type]);
		$title = $this->ecLine($arguments, 'title', 255);
		if ($title === '') {
			throw $this->ecBad('title is empty.');
		}
		if ($type !== $old['type'] && $code === null) {
			throw $this->ecBad('A code of type ' . $old['type'] . ' does not work as ' . $type . '. Send the new ' . (str_starts_with($type, 'url_') ? 'urls' : 'code') . ' in the same call.');
		}
		if (array_diff_key($arguments, ['id' => 1, 'confirm' => 1, 'expected_hash' => 1]) === []) {
			throw $this->ecBad('Say what to change: title, code, urls, type or position.');
		}
		$row = $this->ecPrepare(array_replace($old, [
			'title'    => $title ?? $old['title'],
			'type'     => $type,
			'position' => $place ?? ($type === $old['type'] ? $old['position'] : self::POSITIONS[$type][0]),
			'code'     => $code ?? $old['code'],
		]));
		$this->ecRequireTime($row);
		$after  = array_replace($before, [$old['id'] => $row]);
		$done   = $this->ecApply($arguments, $before, $after, function () use ($row): array { $this->ecStore($row); return []; });
		$answer = ['done' => 'Saved.', 'asset' => $this->ecView($done['rows'][$old['id']], $done['running'])];
		if ($old['title'] !== $row['title']) {
			$answer['old_title'] = $old['title'];
		}
		if (($findings = $this->ecFindings($row)) !== []) {
			$answer['look_at'] = $findings;
		}
		if (isset($row['notices'])) {
			$answer['notices'] = $row['notices'];
		}

		return ToolResult::json($answer + $this->ecOutcome($done));
	}
}
