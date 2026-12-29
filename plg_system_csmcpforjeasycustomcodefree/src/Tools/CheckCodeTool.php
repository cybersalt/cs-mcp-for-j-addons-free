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

final class CheckCodeTool extends EasycustomcodeToolBase
{
	public function getName(): string { return 'check_easycustomcode_code'; }

	public function getDescription(): string
	{
		return 'Try a code without saving it. CSS and LESS are compiled the way Easy Custom Code does it, with the error and its line, or the CSS that comes out. LESS with a mixin that calls itself without end is refused. In HTML it looks for a comment, a quote, a tag, or one of the elements script, style, textarea, title, template, noscript, iframe and select that is left open, because the rest of the page can then disappear; an open div or p is not reported. JavaScript is only checked for its size and for tags or PHP that do not belong in it: it is not run and its syntax is not tested. To see a code on a page, use create_easycustomcode_preview.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'type' => ['type' => 'string', 'enum' => ['css', 'js', 'html']],
			'code' => ['type' => 'string'],
		], ['type', 'code']);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$type = $this->ecChoice($arguments, 'type', ['css', 'js', 'html']) ?? throw $this->ecBad('type is missing.');
		$code = $this->ecCodeArgument($arguments, $type) ?? throw $this->ecBad('code is missing.');
		$row  = $this->ecPrepare(['id' => 0, 'title' => '', 'type' => $type, 'position' => self::POSITIONS[$type][0], 'code' => $code, 'rules' => '', 'published' => 0]);
		$out  = ['can_be_saved' => true, 'characters' => mb_strlen($code), 'hash' => $this->ecHash($code)];
		if ($type === 'css') {
			$out['compiled'] = mb_substr($row['compiled'], 0, 20000);
			if (mb_strlen($row['compiled']) > 20000) {
				$out['compiled_note'] = 'Only the first 20,000 of ' . number_format(mb_strlen($row['compiled'])) . ' characters are shown.';
			}
			if ($row['compiled'] === '') {
				$out['look_at'] = ['No CSS comes out of this, so nothing would go to the page.'];
			}
		}
		if (($findings = $this->ecFindings($row)) !== []) {
			$out['look_at'] = $findings;
		}
		if (($hosts = $this->ecHosts($row)) !== []) {
			$out['servers_named'] = $hosts;
		}
		$out['not_checked'] = ['css' => 'Whether the selectors match something on the site, and how it looks.', 'js' => 'The JavaScript itself. It was not run, and mistakes in it are not found here. ' . self::HIDDEN_SERVERS, 'html' => 'Scripts in the HTML, open elements such as div and p, and how it looks. ' . self::HIDDEN_SERVERS][$type];

		return ToolResult::json($out);
	}
}
