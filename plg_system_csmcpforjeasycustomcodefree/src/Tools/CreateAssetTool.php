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

final class CreateAssetTool extends EasycustomcodeToolBase
{
	protected const ADDS_ONLY = true;

	public function getName(): string { return 'create_easycustomcode_asset'; }

	public function getDescription(): string
	{
		return 'Add a code (asset): CSS or LESS, JavaScript, HTML, or a list of external stylesheets or scripts. It is stored switched off, at the end of the list. Look at it with create_easycustomcode_preview, limit it to some pages with the Pro tool set_easycustomcode_page_rules, and switch it on with set_easycustomcode_state. The free edition holds one asset; Pro any number. JavaScript, HTML and external scripts need an account whose text filters allow raw HTML.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'type'     => ['type' => 'string', 'enum' => array_keys(self::POSITIONS)],
			'title'    => ['type' => 'string', 'maxLength' => 255, 'description' => 'What it is for. Visitors do not see it.'],
			'position' => ['type' => 'string', 'enum' => ['head', 'footer', 'after_body', 'before_body'], 'description' => 'css, url_css: head. js, url_js: footer (default) or head. html: head (default), after_body or before_body.'],
		] + $this->ecCodeProperties(), ['type', 'title']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$type  = $this->ecChoice($arguments, 'type', array_keys(self::POSITIONS)) ?? throw $this->ecBad('type is missing.');
		$title = $this->ecLine($arguments, 'title', 255) ?? '';
		if ($title === '') {
			throw $this->ecBad('title is missing. Say what the code is for.');
		}
		$code     = $this->ecCodeArgument($arguments, $type) ?? throw $this->ecBad((str_starts_with($type, 'url_') ? 'urls' : 'code') . ' is missing.');
		$position = $this->ecChoice($arguments, 'position', self::POSITIONS[$type]) ?? self::POSITIONS[$type][0];
		$before   = $this->ecRows();
		if ($before !== [] && !$this->ecRunsAsPro()) {
			throw $this->ecBad('The free edition of Easy Custom Code holds one asset, and this site has ' . count($before) . '. Change that one with update_easycustomcode_asset, or delete it first. More assets need the Pro edition.');
		}
		$row    = $this->ecPrepare(['id' => -1, 'title' => $title, 'type' => $type, 'position' => $position, 'code' => $code, 'rules' => '', 'published' => 0]);
		$this->ecRequireTime($row);
		$done   = $this->ecApply($arguments, $before, $before + [-1 => $row], fn () => [$this->ecStore($row)]);
		$id     = $done['ids'][0];
		$answer = ['done' => 'Added, switched off.', 'asset' => $this->ecView($done['rows'][$id], $done['running'])];
		if (($findings = $this->ecFindings($row)) !== []) {
			$answer['look_at'] = $findings;
		}
		if (isset($row['notices'])) {
			$answer['notices'] = $row['notices'];
		}

		return ToolResult::json($answer + $this->ecOutcome($done) + ['next' => 'Try it with create_easycustomcode_preview, then switch it on with set_easycustomcode_state.']);
	}
}
