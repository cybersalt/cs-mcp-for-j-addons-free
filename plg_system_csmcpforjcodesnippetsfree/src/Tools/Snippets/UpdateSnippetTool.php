<?php
/**
 * @package     MCP for Code Snippets
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\Snippets;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcodesnippetsfree\Tools\CodesnippetsToolBase;
use Joomla\CMS\User\User;

final class UpdateSnippetTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'update_code_snippet'; }

	public function getDescription(): string
	{
		return 'Changes a code snippet: title, code, alias, place or shortcode, category, access level, language, tags, note. Only what you send changes; code is replaced as a whole. The type stays as it is. '
			. 'Read the snippet first with get_code_snippet: the old code is gone after this, and the answer gives only its length and sha256. A change of a published snippet, or of one a published snippet calls, saves nothing until confirm: true. The same rules for PHP, JavaScript, CSS and HTML as in create_code_snippet.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->csSchema(['id' => ['type' => 'integer', 'description' => 'Snippet id.']] + $this->csFieldSchema() + ['confirm' => $this->csAskSchema()], ['id']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.edit');
		$before = $this->csRow($this->csInt($arguments['id'], 'id', 1));
		$this->csRequire($actor, 'core.edit', $before);
		if (array_diff_key($arguments, ['id' => 1, 'confirm' => 1]) === []) {
			$this->csBad('Say what to change.');
		}
		$this->csCheckedOut($before);
		$before['tags'] = $this->csTagIds($before['id']);
		$sent = $arguments;
		foreach (['title' => 'title', 'alias' => 'alias', 'code' => 'code', 'note' => 'note'] as $name => $col) {
			if (($arguments[$name] ?? null) === $before[$col] && ($name !== 'code' || $this->csMayRead($before))) {
				unset($sent[$name]); // the same again is no change
			}
		}
		$row = $this->csTakeFields($sent, $before, $this->csAll());
		if ($row['catid'] !== $before['catid']) {
			$this->csRequire($actor, 'core.edit', $row);
			$this->csRequire($actor, 'core.create', $row);
		}

		return $this->csSave($arguments, $row, $before);
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['id', 'insertion', 'location', 'run_content_plugins', 'script_loading', 'category_id', 'access', 'language', 'tag_ids']; }
}
