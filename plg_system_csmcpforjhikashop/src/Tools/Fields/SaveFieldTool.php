<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Fields;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/**
 * Create or change one record of HikaShop custom fields (on products, categories, addresses, users, orders,
 * order items, entries; HikaShop → Display → Custom fields). A new field becomes a column: HikaShop's
 * class->save() runs ALTER TABLE … ADD `<field_namekey>`, and only its form (saveForm()) checks the name.
 * The same checks run here: field_table and field_type from HikaShop's own lists, field_namekey a-z 0-9 _
 * (at most 50, starting with a letter, not one of HikaShop's reserved words, not a column that exists).
 */
final class SaveFieldTool extends AbstractTool
{
	use HikashopBootTrait;

	/** HikaShop 6.8.4's reserved column names (classes/field.php saveForm()). */
	private const RESERVED = 
		'ACCESSIBLE ADD ALL ALTER ANALYZE AND AS ASC ASENSITIVE BEFORE BETWEEN BIGINT BINARY BLOB BOTH BY CALL CASCADE '
		. 'CASE CHANGE CHAR CHARACTER CHECK COLLATE COLUMN CONDITION CONSTRAINT CONTINUE CONVERT CREATE CROSS '
		. 'CURRENT_DATE CURRENT_TIME CURRENT_TIMESTAMP CURRENT_USER CURSOR DATABASE DATABASES DAY_HOUR DAY_MICROSECOND '
		. 'DAY_MINUTE DAY_SECOND DEC DECIMAL DECLARE DEFAULT DELAYED DELETE DESC DESCRIBE DETERMINISTIC DISTINCT '
		. 'DISTINCTROW DIV DOUBLE DROP DUAL EACH ELSE ELSEIF ENCLOSED ESCAPED EXISTS EXIT EXPLAIN FALSE FETCH FLOAT '
		. 'FLOAT4 FLOAT8 FOR FORCE FOREIGN FROM FULLTEXT GRANT GROUP HAVING HIGH_PRIORITY HOUR_MICROSECOND HOUR_MINUTE '
		. 'HOUR_SECOND IF IGNORE IN INDEX INFILE INNER INOUT INSENSITIVE INSERT INT INT1 INT2 INT3 INT4 INT8 INTEGER '
		. 'INTERVAL INTO IS ITERATE JOIN KEY KEYS KILL LEADING LEAVE LEFT LIKE LIMIT LINEAR LINES LOAD LOCALTIME '
		. 'LOCALTIMESTAMP LOCK LONG LONGBLOB LONGTEXT LOOP LOW_PRIORITY MASTER_SSL_VERIFY_SERVER_CERT MATCH MAXVALUE '
		. 'MEDIUMBLOB MEDIUMINT MEDIUMTEXT MIDDLEINT MINUTE_MICROSECOND MINUTE_SECOND MOD MODIFIES NATURAL NOT '
		. 'NO_WRITE_TO_BINLOG NULL NUMERIC ON OPTIMIZE OPTION OPTIONALLY OR ORDER OUT OUTER OUTFILE PRECISION PRIMARY '
		. 'PROCEDURE PURGE RANGE READ READS READ_WRITE REAL REFERENCES REGEXP RELEASE RENAME REPEAT REPLACE REQUIRE '
		. 'RESIGNAL RESTRICT RETURN REVOKE RIGHT RLIKE SCHEMA SCHEMAS SECOND_MICROSECOND SELECT SENSITIVE SEPARATOR SET '
		. 'SHOW SIGNAL SMALLINT SPATIAL SPECIFIC SQL SQLEXCEPTION SQLSTATE SQLWARNING SQL_BIG_RESULT SQL_CALC_FOUND_ROWS '
		. 'SQL_SMALL_RESULT SSL STARTING STRAIGHT_JOIN TABLE TERMINATED THEN TINYBLOB TINYINT TINYTEXT TO TRAILING '
		. 'TRIGGER TRUE UNDO UNION UNIQUE UNLOCK UNSIGNED UPDATE USAGE USE USING UTC_DATE UTC_TIME UTC_TIMESTAMP VALUES '
		. 'VARBINARY VARCHAR VARCHARACTER VARYING WHEN WHERE WHILE WITH WRITE XOR YEAR_MONTH ZEROFILL GENERAL '
		. 'IGNORE_SERVER_IDS MASTER_HEARTBEAT_PERIOD SLOW ALIAS OPTIONS RELATED IMAGES FILES CATEGORIES PRICES VARIANTS '
		. 'CHARACTERISTICS TAGS ID USERNAME PASSWORD CATEGORY PRICE CHARACTERISTIC SHIPPING PAYMENT ORDER_FULL_TAX '
		. 'ORDER_PRODUCT ADDRESS USER JOOMLA_USERS USERGROUPS PRODUCT_FILES PRODUCT_IMAGES ';

	private const HELP = 'A new field needs field_table (product, category, address, user, order, item, entry, contact), field_realname, field_namekey (a-z, 0-9 and _, starting with a letter, at most 50; made from field_realname when left out; can\'t be changed later), field_type (text, textarea, singledropdown, radio, checkbox, date, zone…, as HikaShop lists for that table), field_published, field_frontcomp / field_backend. field_options is an object of settings (saved the way HikaShop saves them). field_value lists the choices as HikaShop stores them.';

	public function getName(): string { return 'save_hikashop_field'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop custom fields (on products, categories, addresses, users, orders, order items, entries; HikaShop → Display → Custom fields). Needs core.admin on HikaShop, like HikaShop, and goes through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. ' . self::HELP;
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('field', self::HELP); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('field', $arguments, $actor, function (object $obj, ?array $before): ?string {
			if ($before !== null) {
				foreach (['field_namekey', 'field_table'] as $col) {
					if (isset($obj->$col) && (string) $obj->$col !== (string) ($before[$col] ?? '')) {
						return $col . ' can\'t be changed once the field exists (it names the column HikaShop made for it).';
					}
				}
			}

			$table = (string) ($obj->field_table ?? $before['field_table'] ?? '');

			// HikaShop's tables for custom fields, plus the plg.* ones a HikaShop plugin adds (type.fields).
			if (!preg_match('/^(product|category|user|address|order|item|entry|contact|plg\.[a-z0-9_]+)$/', $table)) {
				return 'field_table must be one of product, category, user, address, order, item, entry, contact (or a HikaShop plugin\'s plg.… table).';
			}

			if (isset($obj->field_type)) {
				$types = hikashop_get('type.fields');
				$types->load($table);

				if (!\is_array($types->allValues ?? null) || !isset($types->allValues[(string) $obj->field_type])) {
					return 'field_type "' . $obj->field_type . '" is not a field type HikaShop offers for ' . $table . ' (' . implode(', ', array_keys((array) ($types->allValues ?? []))) . ').';
				}
			}

			if ($before === null) {
				if (trim((string) ($obj->field_realname ?? '')) === '') {
					return 'field_realname is needed for a new field.';
				}

				if (empty($obj->field_type)) {
					return 'field_type is needed for a new field.';
				}

				// As HikaShop's form: the name in lower case without other characters.
				if (empty($obj->field_namekey)) {
					$obj->field_namekey = (string) preg_replace('/[^a-z0-9_]/', '', strtolower((string) $obj->field_realname));
				}

				$key = (string) $obj->field_namekey;

				if (!preg_match('/^[a-z][a-z0-9_]{0,49}$/', $key)) {
					return 'field_namekey takes a-z, 0-9 and _ only, starting with a letter, at most 50 characters.';
				}

				if ($table !== 'contact' && \in_array(strtoupper($key), explode(' ', trim(self::RESERVED)), true)) {
					return 'The column name "' . $key . '" is reserved in HikaShop. Use another field_namekey.';
				}

				foreach ($table === 'item' ? ['cart_product', 'order_product', 'product'] : [$table] as $t) {
					if (!str_starts_with($t, 'plg.') && isset($this->hkColumns($t)[$key])) {
						return 'The column "' . $key . '" already exists in #__hikashop_' . $t . '. Use another field_namekey.';
					}
				}
			}

			return null;
		});
	}
}
