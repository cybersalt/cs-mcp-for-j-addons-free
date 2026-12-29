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

final class CreateSnippetTool extends CodesnippetsToolBase
{
	public function getName(): string { return 'create_code_snippet'; }

	public function getDescription(): string
	{
		return 'Creates a code snippet. It is always unpublished, so nothing runs until set_code_snippet_state publishes it. Without a location or shortcode it gets the place Code Snippets itself starts with; it is for access level Public, all languages and every page unless you say otherwise. '
			. 'PHP needs a Super User; its syntax is checked, the code is not run. JavaScript, CSS and files need an account whose text filters allow raw HTML; HTML and text follow the account\'s text filters.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		$fields = $this->csFieldSchema();

		return $this->csSchema([
			'title' => $fields['title'],
			'type'  => ['type' => 'string', 'enum' => ['html', 'text', 'css', 'css_file', 'js', 'js_file', 'php'], 'description' => 'Cannot be changed later.'],
		] + $fields + ['confirm' => $this->csAskSchema()], ['title', 'type', 'code']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$this->csRequire($actor, 'core.create');
		$type = $this->csEnum($arguments['type'], 'type', array_keys(self::$csTypes));
		$rows = $this->csAll();
		$row  = $this->csTakeFields($arguments, $this->csNewRow($type), $rows);
		if ($row['catid'] === 0) {
			$this->csBad('Code Snippets has no category yet. Make one with create_category of MCP4J, extension com_tassoscodesnippets, and send its id as category_id.');
		}
		$this->csRequire($actor, 'core.create', $row);
		if ($row['alias'] === '') {
			$row['alias'] = $this->csFreeAlias($row['title'], $rows);
		}

		return $this->csSave($arguments, $row, null, ['type' => $type] + ($row['insertion_method'] === 'shortcode' ? ['shortcode' => '{tcs snippet.' . $row['alias'] . '}'] : ['location' => $row['location']]));
	}

	/** Shown in MCP4J's call log; the code never is. */
	public function getSettingsArguments(): array { return ['type', 'insertion', 'location', 'run_content_plugins', 'script_loading', 'category_id', 'access', 'language', 'tag_ids']; }
}
