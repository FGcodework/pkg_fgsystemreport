<?php
/**
 * @version    CVS: 1.0.0
 * @package    Com_Fgsystemreport
 * @author     Fero
 * @copyright  2025 Abdulgani; FG rebrand and modifications (c) 2026 Fero
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Fg\Component\Fgsystemreport\Administrator\Helper;
// No direct access
defined('_JEXEC') or die;

use \Joomla\CMS\Factory;
use \Joomla\CMS\Language\Text;
use \Joomla\CMS\Uri\Uri;
use \Joomla\CMS\Cache\CacheControllerFactoryInterface;
use \Joomla\CMS\Access\Access;
use \Joomla\CMS\Component\ComponentHelper;

/**
 * Fgsystemreport helper.
 *
 * @since  1.0.0
 */
class FgsystemreportHelper
{
	/**
	 * Gets the files attached to an item
	 *
	 * @param   int     $pk     The item's id
	 *
	 * @param   string  $table  The table's name
	 *
	 * @param   string  $field  The field's name
	 *
	 * @return  array  The files
	 */

	/**
	 * Get the ordered list of installed extensions with translated names,
	 * package grouping and available-update info. Shared by the PDF report
	 * and the dashboard view.
	 *
	 * Each item gets extra properties: display_name, installed_version,
	 * available_version, is_package, is_child, parent_package, has_update.
	 *
	 * @param   bool  $includeCore  Include Joomla core (locked) extensions
	 *
	 * @return  array  Ordered list of extension objects
	 */

	/**
	 * Cached wrapper around buildSecurityChecks(). The underlying checks
	 * involve several outbound network calls (Joomla version, SSL
	 * certificate, exposed-file probes) and a full extensions table scan
	 * with per-extension language loading - expensive enough that running
	 * it on every single page load (dashboard + Security Check) adds up,
	 * especially when outbound connections are slow or blocked and each
	 * one has to time out. Cached for 60 minutes via Joomla's own cache
	 * controller; pass $forceRefresh (e.g. from a "Check again" button) to
	 * discard the cached result and recompute immediately.
	 *
	 * @param   string|null  $precomputedLatestVersion  Already-fetched Joomla
	 *                                                   version, to avoid a
	 *                                                   second live check
	 * @param   array|null   $precomputedExtensions      Already-fetched
	 *                                                    getInstalledExtensions(true)
	 *                                                    result, to avoid a
	 *                                                    second full table scan
	 * @param   bool         $forceRefresh               Discard the cache and
	 *                                                    recompute now
	 *
	 * @return  array
	 */
	/**
	 * Turn a set of Security Check results (from getSecurityChecks()) into
	 * a single 0-100 "site health" score plus a short list of the most
	 * important things to fix - meant for an executive-summary view (e.g.
	 * the front page of the PDF report) rather than the full detail table.
	 *
	 * Scoring: starts at 100, -15 per 'danger' finding, -5 per 'warning'
	 * finding, floor 0. 'ok'/'info' findings don't affect the score.
	 *
	 * @param   array  $checks  Result of getSecurityChecks()
	 *
	 * @return  object  ->score (int 0-100), ->dangerCount (int),
	 *                  ->warningCount (int), ->topRecommendations (array
	 *                  of objects with ->label and ->note, worst first,
	 *                  max 3)
	 */
	public static function calculateSecurityScore(array $checks): object
	{
		$score        = 100;
		$dangerCount  = 0;
		$warningCount = 0;
		$dangerItems  = [];
		$warningItems = [];

		foreach ($checks as $check) {
			if ($check->status === 'danger') {
				$dangerCount++;
				$score -= 15;

				if ($check->note !== '') {
					$dangerItems[] = $check;
				}
			} elseif ($check->status === 'warning') {
				$warningCount++;
				$score -= 5;

				if ($check->note !== '') {
					$warningItems[] = $check;
				}
			}
		}

		$topRecommendations = array_slice(array_merge($dangerItems, $warningItems), 0, 3);

		$result                     = new \stdClass();
		$result->score              = max(0, min(100, $score));
		$result->dangerCount        = $dangerCount;
		$result->warningCount       = $warningCount;
		$result->topRecommendations = $topRecommendations;

		return $result;
	}

	/**
	 * Ids of all user groups that hold core.admin (not just the default
	 * "Super Users" group, id 8). Falls back to 8 if none can be determined.
	 *
	 * @return  int[]
	 */
	public static function getSuperUserGroupIds(): array
	{
		static $ids = null;

		if ($ids === null) {
			try {
				$db  = Factory::getContainer()->get('DatabaseDriver');
				$all = $db->setQuery('SELECT id FROM #__usergroups')->loadColumn() ?: [];
				$ids = array_values(array_map('intval', array_filter($all, static function ($groupId) {
					return Access::checkGroup((int) $groupId, 'core.admin');
				})));
			} catch (\Throwable $e) {
				$ids = [];
			}

			if (!$ids) {
				$ids = [8];
			}
		}

		return $ids;
	}

	/**
	 * Where to fix each missing header: the Joomla HTTP Headers plugin can set
	 * X-Frame-Options and Referrer-Policy but not X-Content-Type-Options.
	 *
	 * @param   string[]  $missing  names from ExtraChecksHelper::missingSecurityHeaders()
	 *
	 * @since   1.13.35
	 */
	public static function headerHints(array $missing): string
	{
		$hints = '';

		if (count(array_diff($missing, ['X-Content-Type-Options']))) {
			$hints .= ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_HEADERS_HINT_PLUGIN');
		}

		if (in_array('X-Content-Type-Options', $missing, true)) {
			$hints .= ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_HEADERS_HINT_NOSNIFF');
		}

		return $hints;
	}

	/**
	 * Is the plugin installed and enabled?
	 *
	 * @since  1.17.0
	 */
	public static function pluginEnabled(string $folder, string $element): bool
	{
		try {
			$db = Factory::getContainer()->get('DatabaseDriver');

			return (int) $db->setQuery(
				$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__extensions'))
					->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
					->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
					->where($db->quoteName('element') . ' = ' . $db->quote($element))
					->where($db->quoteName('enabled') . ' = 1')
			)->loadResult() > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * Installed system plugins that act as a firewall, enabled and disabled.
	 *
	 * @return  array{active:list<string>,disabled:list<string>}
	 *
	 * @since   1.18.5
	 */
	public static function firewallPlugins(): array
	{
		try {
			$db   = Factory::getContainer()->get('DatabaseDriver');
			$rows = $db->setQuery(
				$db->getQuery(true)->select([$db->quoteName('element'), $db->quoteName('enabled')])
					->from($db->quoteName('#__extensions'))
					->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
					->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
					->where($db->quoteName('element') . ' IN (' . implode(',', array_map([$db, 'quote'], array_keys(HardeningHelper::FIREWALL_PLUGINS))) . ')')
			)->loadAssocList();

			return HardeningHelper::firewallsFromPlugins($rows ?: []);
		} catch (\Throwable $e) {
			return ['active' => [], 'disabled' => []];
		}
	}

	/**
	 * User-Agent for the requests this component sends to its own site
	 * ("FG-System-Report/1.18.5 (self-check)").
	 *
	 * @since  1.18.5
	 */
	public static function selfUserAgent(): string
	{
		static $ua = null;

		if ($ua === null) {
			try {
				$ua = HardeningHelper::userAgent(self::getOwnVersion());
			} catch (\Throwable $e) {
				$ua = HardeningHelper::userAgent('');
			}
		}

		return $ua;
	}

	/**
	 * Is this extension part of Joomla itself (updated with the core)?
	 * Protected extensions and those whose manifest author is the Joomla! Project.
	 *
	 * @since  1.13.34
	 */
	public static function isCoreExtension(string $manifestCache, int $protected = 0): bool
	{
		if ($protected === 1) {
			return true;
		}

		$m = json_decode($manifestCache, true);

		return is_array($m) && isset($m['author']) && stripos((string) $m['author'], 'Joomla! Project') !== false;
	}

	/**
	 * Drop the cached Security Check result, so the next view re-runs the
	 * checks. Called when something the checks depend on changed (extension
	 * installed/removed/enabled/disabled, Global Configuration saved).
	 */
	public static function flushSecurityCache(): void
	{
		try {
			Factory::getContainer()->get(CacheControllerFactoryInterface::class)
				->createCacheController('callback', ['defaultgroup' => 'com_fgsystemreport', 'lifetime' => 60])
				->clean();
		} catch (\Throwable $e) {
			// Cache unavailable - nothing cached to drop.
		}
	}

	public static function getSecurityChecks(
		?string $precomputedLatestVersion = null,
		?array $precomputedExtensions = null,
		bool $forceRefresh = false
	): array {
		try {
			$cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
				->createCacheController('callback', ['defaultgroup' => 'com_fgsystemreport', 'lifetime' => 60]);

			if ($forceRefresh) {
				$cache->clean();
			}

			return AcceptedRiskHelper::apply((array) $cache->get(
				[self::class, 'buildSecurityChecks'],
				[$precomputedLatestVersion, $precomputedExtensions],
				'security-checks'
			));
		} catch (\Throwable $e) {
			// Cache unavailable for any reason (e.g. disabled/misconfigured
			// cache handler) - fall back to computing directly rather than
			// breaking the page.
			return AcceptedRiskHelper::apply(self::buildSecurityChecks($precomputedLatestVersion, $precomputedExtensions));
		}
	}

	/**
	 * Run a set of security/health checks on the site.
	 *
	 * Each item: label, status (ok|warning|danger|info), value, note.
	 *
	 * @return  array
	 */
	public static function buildSecurityChecks(?string $precomputedLatestVersion = null, ?array $precomputedExtensions = null): array
	{
		$app    = Factory::getApplication();
		$db     = Factory::getContainer()->get('DatabaseDriver');
		$checks = [];

		$add = static function (string $label, string $status, string $value, string $note = '') use (&$checks) {
			$checks[] = (object) [
				'key'    => $label,
				'label'  => Text::_($label),
				'status' => $status,
				'value'  => $value,
				'note'   => $note,
			];
		};

		// 1) Joomla core version vs. the latest available release.
		// Prefers a live check against the official Joomla download servers;
		// falls back to the local #__updates cache if outbound HTTPS is
		// blocked (common on some shared hosting) - so the check still works
		// even without network access, just less precisely.
		// A caller that already fetched the latest version (e.g. the
		// dashboard) can pass it in to avoid a second network round-trip.
		$latest = $precomputedLatestVersion ?? self::fetchLatestJoomlaVersion();

		if ($latest !== null) {
			if (version_compare(JVERSION, $latest, '<')) {
				$add('COM_FGSYSTEMREPORT_SEC_JOOMLA_CORE', 'warning', JVERSION,
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_JOOMLA_UPDATE_AVAILABLE', $latest));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_JOOMLA_CORE', 'ok', JVERSION,
					Text::_('COM_FGSYSTEMREPORT_SEC_JOOMLA_UP_TO_DATE'));
			}
		} else {
			// Live check unreachable - fall back to the local update cache
			$coreUpdate = $db->setQuery(
				'SELECT version FROM #__updates WHERE extension_id = 700'
			)->loadResult();

			if ($coreUpdate) {
				$add('COM_FGSYSTEMREPORT_SEC_JOOMLA_CORE', 'danger', JVERSION,
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_JOOMLA_UPDATE_AVAILABLE', $coreUpdate));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_JOOMLA_CORE', 'info', JVERSION,
					Text::_('COM_FGSYSTEMREPORT_SEC_JOOMLA_CORE_UNVERIFIED'));
			}
		}

		// 2) PHP version vs. security-support EOL.
		//
		// *** UPDATE THIS TABLE ONCE A YEAR ***
		// PHP releases exactly one new minor version every November and
		// publishes EOL dates well in advance - see https://www.php.net/supported-versions.php
		// Last verified: 2026-09 (added 8.5, EOL 2029-12-31; 8.1-8.4
		// dates confirmed unchanged under PHP's 2-year-active +
		// 2-year-security-only policy).
		$phpEol = [
			'7.4' => '2022-11-28',
			'8.0' => '2023-11-26',
			'8.1' => '2025-12-31',
			'8.2' => '2026-12-31',
			'8.3' => '2027-12-31',
			'8.4' => '2028-12-31',
			'8.5' => '2029-12-31',
		];
		$phpMinor = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

		if (isset($phpEol[$phpMinor])) {
			$eolTs = strtotime($phpEol[$phpMinor]);
			if ($eolTs < time()) {
				$add('COM_FGSYSTEMREPORT_SEC_PHP', 'danger', PHP_VERSION,
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_PHP_EOL', $phpEol[$phpMinor]));
			} elseif ($eolTs < strtotime('+6 months')) {
				$add('COM_FGSYSTEMREPORT_SEC_PHP', 'warning', PHP_VERSION,
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_PHP_EOL_SOON', $phpEol[$phpMinor]));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_PHP', 'ok', PHP_VERSION,
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_PHP_SUPPORTED', $phpEol[$phpMinor]));
			}
		} else {
			// A PHP version newer than this table knows about (this
			// component hasn't been updated since it was released) is,
			// by definition, still within its first ~2 years of support -
			// treat it as fine rather than showing a blank, uncoloured
			// "info" row, but say so explicitly since we can't state an
			// exact EOL date for it.
			$latestKnownMinor = array_key_last($phpEol);

			if (version_compare($phpMinor, $latestKnownMinor, '>')) {
				$add('COM_FGSYSTEMREPORT_SEC_PHP', 'ok', PHP_VERSION,
					Text::_('COM_FGSYSTEMREPORT_SEC_PHP_NEWER_THAN_KNOWN'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_PHP', 'info', PHP_VERSION, '');
			}
		}

		// 2b) Database type and version vs. Joomla's minimum supported
		// version. As of Joomla 6 these are unchanged from Joomla 5:
		// MySQL 8.0.13+, MariaDB 10.4+, PostgreSQL 12+ (verified against
		// Joomla's own technical requirements docs, 2026-09) - update if
		// a future Joomla release raises them.
		$dbType = method_exists($db, 'getServerType') ? $db->getServerType() : $db->name;
		$dbVersion = $db->getVersion();

		$dbLabels = [
			'mysql'      => 'MySQL',
			'mariadb'    => 'MariaDB',
			'postgresql' => 'PostgreSQL',
			'pgsql'      => 'PostgreSQL',
			'sqlsrv'     => 'SQL Server',
			'sqlazure'   => 'SQL Server',
		];
		$dbLabel = $dbLabels[$dbType] ?? ucfirst((string) $dbType);

		// Extract a clean "X.Y.Z" from strings like "8.0.36-cll-lve" or "10.11.6-MariaDB"
		preg_match('/(\d+)\.(\d+)(?:\.(\d+))?/', (string) $dbVersion, $vm);
		$dbMajor = isset($vm[1]) ? (int) $vm[1] : 0;
		$dbMinor = isset($vm[2]) ? (int) $vm[2] : 0;
		$dbPatch = isset($vm[3]) ? (int) $vm[3] : 0;

		$dbStatus = 'info';
		$dbNote   = '';

		// Joomla 5/6 minimum requirements
		if ($dbType === 'mariadb' || stripos((string) $dbVersion, 'mariadb') !== false) {
			$dbLabel = 'MariaDB';
			if ($dbMajor < 10 || ($dbMajor === 10 && $dbMinor < 4) || ($dbMajor === 10 && $dbMinor === 4 && $dbPatch < 5)) {
				$dbStatus = 'warning';
				$dbNote   = Text::sprintf('COM_FGSYSTEMREPORT_SEC_DB_MIN_VERSION', 'MariaDB 10.4.5+');
			} else {
				$dbStatus = 'ok';
			}
		} elseif ($dbType === 'mysql') {
			if ($dbMajor < 8 || ($dbMajor === 8 && $dbMinor === 0 && $dbPatch < 13)) {
				$dbStatus = 'warning';
				$dbNote   = Text::sprintf('COM_FGSYSTEMREPORT_SEC_DB_MIN_VERSION', 'MySQL 8.0.13+');
			} else {
				$dbStatus = 'ok';
			}
		} elseif (in_array($dbType, ['postgresql', 'pgsql'], true)) {
			if ($dbMajor < 12) {
				$dbStatus = 'warning';
				$dbNote   = Text::sprintf('COM_FGSYSTEMREPORT_SEC_DB_MIN_VERSION', 'PostgreSQL 12+');
			} else {
				$dbStatus = 'ok';
			}
		}

		$add('COM_FGSYSTEMREPORT_SEC_DB_VERSION', $dbStatus, $dbLabel . ' ' . $dbVersion, $dbNote);

		// 2c) PHP extensions required by Fero's own custom Joomla extensions
		// (Favicon Manager, phocaimage, Watermark plugin, Quick Admin Notes,
		// Simple Adminer, HTML5 Flipping Book / Thumbler, etc.)
		$phpExtensions = [
			'gd'          => 'COM_FGSYSTEMREPORT_SEC_EXT_GD_NOTE',
			'imagick'     => 'COM_FGSYSTEMREPORT_SEC_EXT_IMAGICK_NOTE',
			'exif'        => 'COM_FGSYSTEMREPORT_SEC_EXT_EXIF_NOTE',
			'openssl'     => 'COM_FGSYSTEMREPORT_SEC_EXT_OPENSSL_NOTE',
			'pdo_mysql'   => 'COM_FGSYSTEMREPORT_SEC_EXT_PDOMYSQL_NOTE',
			'curl'        => 'COM_FGSYSTEMREPORT_SEC_EXT_CURL_NOTE',
			'zip'         => 'COM_FGSYSTEMREPORT_SEC_EXT_ZIP_NOTE',
		];

		foreach ($phpExtensions as $extName => $noteKey) {
			$loaded = extension_loaded($extName);
			$note   = Text::_($noteKey);

			// Imagick: also flag missing SVG delegate (used by Favicon Manager for SVG favicons)
			if ($extName === 'imagick' && $loaded && class_exists('\Imagick')) {
				$formats = \Imagick::queryFormats('SVG');
				if (empty($formats)) {
					$add('COM_FGSYSTEMREPORT_SEC_EXT_IMAGICK', 'warning', Text::_('JYES'),
						Text::_('COM_FGSYSTEMREPORT_SEC_EXT_IMAGICK_NO_SVG'));
					continue;
				}
			}

			$label = 'COM_FGSYSTEMREPORT_SEC_EXT_' . strtoupper(str_replace('_', '', $extName));
			$add($label, $loaded ? 'ok' : 'warning', $loaded ? Text::_('JYES') : Text::_('JNO'),
				$loaded ? '' : $note);
		}

		// 3) configuration.php permissions
		$configFile = JPATH_CONFIGURATION . '/configuration.php';

		if (is_file($configFile)) {
			$perms = fileperms($configFile) & 0777;
			$permsText = sprintf('%o', $perms);

			if ($perms & 0002) {
				$add('COM_FGSYSTEMREPORT_SEC_CONFIG_PERMS', 'danger', $permsText,
					Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_WORLD_WRITABLE'));
			} elseif (is_writable($configFile)) {
				$add('COM_FGSYSTEMREPORT_SEC_CONFIG_PERMS', 'warning', $permsText,
					Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_WRITABLE'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_CONFIG_PERMS', 'ok', $permsText,
					Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_OK'));
			}
		}

		// 3b) Publicly exposed sensitive files (.env, .git, backup/config
		// leftovers, phpinfo scripts) - a live check against the site's own
		// front end, since these are usually forgotten cleanup steps.
		$exposedCheck = self::checkExposedSensitiveFiles();

		if (!$exposedCheck->available) {
			$add('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_CHECK_FAILED'));
		} elseif (!empty($exposedCheck->exposed)) {
			$add('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES', 'danger', (string) count($exposedCheck->exposed),
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_FOUND', implode(', ', $exposedCheck->exposed)));
		} elseif (!empty($exposedCheck->blocked)) {
			// The firewall refused some probes (it takes them for a scanner): those files were never looked at
			$fw = implode(', ', array_unique(array_values($exposedCheck->blocked)));
			$add('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES', 'info', Text::sprintf('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_BLOCKED_VALUE', $fw),
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_BLOCKED', implode(', ', array_keys($exposedCheck->blocked)), $fw,
					!empty($_SERVER['SERVER_ADDR']) ? ' (' . $_SERVER['SERVER_ADDR'] . ')' : '')
				. (in_array('SiteOps Suite', $exposedCheck->blocked, true) ? ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_BLOCKED_SITEOPS') : ''));
		} elseif ($exposedCheck->soft404) {
			// Judged by the content of the files; the site itself answers 200 to addresses that do not exist
			$add('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_SOFT_404_CHECKED'));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES', 'ok', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_EXPOSED_FILES_NONE'));
		}

		// 3b2) Error pages that show server paths or a stack trace
		if ($exposedCheck->available) {
			if ($exposedCheck->leak) {
				$add('COM_FGSYSTEMREPORT_SEC_ERROR_LEAK', 'warning', Text::_('JYES'), Text::_('COM_FGSYSTEMREPORT_SEC_ERROR_LEAK_FOUND'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_ERROR_LEAK', 'ok', Text::_('JNO'), '');
			}
		}

		// 3c) Web application firewall: a Joomla extension (SiteOps Suite, Admin Tools ...) or
		// a CDN / proxy in front of the site (named by its response headers)
		$fwPlugins = self::firewallPlugins();
		$fwNames   = $fwPlugins['active'];
		$fwHeader  = ExtraChecksHelper::homeHeaders() ? HardeningHelper::firewallFromHeaders(ExtraChecksHelper::homeHeaders()) : '';

		if ($fwHeader !== '') {
			$fwNames[] = $fwHeader;
		}

		if ($fwNames) {
			$add('COM_FGSYSTEMREPORT_SEC_FIREWALL', 'ok', implode(', ', $fwNames), Text::_('COM_FGSYSTEMREPORT_SEC_FIREWALL_OK'));
		} elseif ($fwPlugins['disabled']) {
			$add('COM_FGSYSTEMREPORT_SEC_FIREWALL', 'warning', Text::_('COM_FGSYSTEMREPORT_SEC_FIREWALL_DISABLED'),
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_FIREWALL_DISABLED_NOTE', implode(', ', $fwPlugins['disabled'])));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_FIREWALL', 'info', Text::_('JNONE'), Text::_('COM_FGSYSTEMREPORT_SEC_FIREWALL_NONE'));
		}

		// 4) Debug mode
		$debug = (bool) $app->get('debug');
		$add('COM_FGSYSTEMREPORT_SEC_DEBUG', $debug ? 'warning' : 'ok',
			$debug ? Text::_('JYES') : Text::_('JNO'),
			$debug ? Text::_('COM_FGSYSTEMREPORT_SEC_DEBUG_ON') : '');

		// 5) Error reporting level
		$errRep = (string) $app->get('error_reporting', 'default');
		$errBad = in_array($errRep, ['maximum', 'development'], true);
		$add('COM_FGSYSTEMREPORT_SEC_ERROR_REPORTING', $errBad ? 'warning' : 'ok', $errRep,
			$errBad ? Text::_('COM_FGSYSTEMREPORT_SEC_ERROR_REPORTING_HIGH') : '');

		// 6) HTTPS enforcement (0 = none, 1 = admin only, 2 = entire site)
		$forceSsl = (int) $app->get('force_ssl', 0);
		$sslLabels = [
			0 => Text::_('COM_FGSYSTEMREPORT_SEC_SSL_NONE'),
			1 => Text::_('COM_FGSYSTEMREPORT_SEC_SSL_ADMIN'),
			2 => Text::_('COM_FGSYSTEMREPORT_SEC_SSL_FULL'),
		];
		$add('COM_FGSYSTEMREPORT_SEC_FORCE_SSL', $forceSsl === 2 ? 'ok' : 'warning',
			$sslLabels[$forceSsl] ?? (string) $forceSsl,
			$forceSsl === 2 ? '' : Text::_('COM_FGSYSTEMREPORT_SEC_SSL_RECOMMEND'));

		// 6b) SSL certificate expiry - live check against the site's own
		// domain on port 443, independent of the force_ssl setting above.
		$sslCert = self::checkSslCertificate();

		if ($sslCert === null) {
			$add('COM_FGSYSTEMREPORT_SEC_SSL_CERT', 'info', Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_UNKNOWN'),
				Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_CHECK_FAILED'));
		} else {
			$certValue = $sslCert->validTo . ' (' . $sslCert->daysLeft . ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_DAYS') . ')';
			$certNote  = $sslCert->issuer !== '' ? Text::sprintf('COM_FGSYSTEMREPORT_SEC_SSL_CERT_ISSUER', $sslCert->issuer) : '';

			if ($sslCert->daysLeft < 0) {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_CERT', 'danger', $certValue,
					Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_EXPIRED'));
			} elseif ($sslCert->daysLeft <= 14) {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_CERT', 'danger', $certValue,
					Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_EXPIRING_SOON'));
			} elseif ($sslCert->daysLeft <= 30) {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_CERT', 'warning', $certValue,
					Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_EXPIRING_SOON'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_CERT', 'ok', $certValue, $certNote);
			}

			// 6c) The expiry check above reads the certificate without
			// validating it, so trust (chain, host name) gets its own check.
			$trustError = self::checkSslTrust();

			if ($trustError === null) {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_TRUST', 'info', Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_UNKNOWN'),
					Text::_('COM_FGSYSTEMREPORT_SEC_SSL_CERT_CHECK_FAILED'));
			} elseif ($trustError === '') {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_TRUST', 'ok', Text::_('JYES'), '');
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_SSL_TRUST', 'warning', Text::_('JNO'),
					Text::_('COM_FGSYSTEMREPORT_SEC_SSL_TRUST_FAILED') . ' ' . $trustError);
			}
		}

		// 7) .htaccess present
		$htaccess = is_file(JPATH_ROOT . '/.htaccess');
		$add('COM_FGSYSTEMREPORT_SEC_HTACCESS', $htaccess ? 'ok' : 'info',
			$htaccess ? Text::_('JYES') : Text::_('JNO'),
			$htaccess ? '' : Text::_('COM_FGSYSTEMREPORT_SEC_HTACCESS_MISSING'));

		// 8) Super User accounts (any group with core.admin, not just the
		// default "Super Users" group - a client-created group inherited
		// from it, or core.admin granted directly to another group, would
		// otherwise be invisible here) + stale logins
		$superUserGroupIds = self::getSuperUserGroupIds();

		if (!empty($superUserGroupIds)) {
			$superUsers = $db->setQuery(
				'SELECT DISTINCT u.id, u.username, u.block, u.lastvisitDate, u.registerDate FROM #__users u'
				. ' INNER JOIN #__user_usergroup_map m ON m.user_id = u.id'
				. ' WHERE m.group_id IN (' . implode(',', array_map('intval', $superUserGroupIds)) . ')'
			)->loadObjectList() ?: [];
		} else {
			$superUsers = [];
		}

		$names = [];
		$stale = 0;

		foreach ($superUsers as $su) {
			$never = empty($su->lastvisitDate) || $su->lastvisitDate === '0000-00-00 00:00:00';
			$old   = !$never && strtotime($su->lastvisitDate) < strtotime('-180 days');

			if (!$su->block && ($never || $old)) {
				$stale++;
				$names[] = $su->username . ' (!)';
			} else {
				$names[] = $su->username;
			}
		}

		$suStatus = ($stale > 0 || count($superUsers) > 3) ? 'warning' : 'ok';
		$suNote   = $stale > 0
			? Text::sprintf('COM_FGSYSTEMREPORT_SEC_SUPERUSERS_STALE', $stale)
			: (count($superUsers) > 3 ? Text::_('COM_FGSYSTEMREPORT_SEC_SUPERUSERS_MANY') : '');
		$add('COM_FGSYSTEMREPORT_SEC_SUPERUSERS', $suStatus,
			count($superUsers) . ' (' . implode(', ', $names) . ')', $suNote);

		// 8a) Super Users created recently: an unexpected new administrator
		// account is the most common way an intruder keeps access.
		$newSince = strtotime('-14 days');
		$newNames = [];

		foreach ($superUsers as $su) {
			if (!$su->block && !empty($su->registerDate) && strtotime($su->registerDate . ' UTC') >= $newSince) {
				$newNames[] = $su->username . ' (' . substr((string) $su->registerDate, 0, 10) . ')';
			}
		}

		if ($newNames) {
			$add('COM_FGSYSTEMREPORT_SEC_SUPERUSERS_NEW', 'warning', (string) count($newNames),
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_SUPERUSERS_NEW_FOUND', implode(', ', $newNames)));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_SUPERUSERS_NEW', 'ok', '0', '');
		}

		// 8b) Failed Super User login attempts, from Joomla's own User
		// Actions Log (requires the "Action Log - Joomla" plugin to be
		// enabled - Joomla logs failed backend logins there by design).
		$actionLogEnabled = (int) $db->setQuery(
			"SELECT COUNT(*) FROM #__extensions WHERE type = 'plugin' AND folder = 'actionlog'"
			. " AND element = 'joomla' AND enabled = 1"
		)->loadResult();

		if (!$actionLogEnabled) {
			$add('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS_LOG_DISABLED'));
		} else {
			$superUserNames = array_map(static function ($su) {
				return $su->username;
			}, $superUsers);

			$params     = ComponentHelper::getParams('com_fgsystemreport');
			$windowDays = max(1, (int) $params->get('failed_login_days', 7));
			$dangerAt   = max(1, (int) $params->get('failed_login_threshold', 10));

			$failedCount = 0;

			if (!empty($superUserNames)) {
				try {
					// Fetch candidate rows without filtering by username in SQL
					// (the message column is JSON, so a LIKE substring match
					// against it is imprecise - e.g. a user named "admin" would
					// match "administrator", "com_admin", "admin2"...). The row
					// count in a security-event log over a short window is
					// small, so filtering exactly in PHP is cheap.
					$rows = $db->setQuery(
						$db->getQuery(true)
							->select(['message'])
							->from($db->quoteName('#__action_logs'))
							->where($db->quoteName('message_language_key') . ' LIKE ' . $db->quote('%LOGIN_FAILED%'))
							->where('log_date >= ' . $db->quote(date('Y-m-d H:i:s', strtotime('-' . $windowDays . ' days'))))
					)->loadColumn() ?: [];

					foreach ($rows as $rawMessage) {
						$decoded = json_decode((string) $rawMessage, true);

						if (is_array($decoded) && isset($decoded['username'])
							&& in_array($decoded['username'], $superUserNames, true)) {
							$failedCount++;
						}
					}
				} catch (\Throwable $e) {
					$failedCount = 0;
				}
			}

			if ($failedCount > $dangerAt) {
				$add('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS', 'danger', (string) $failedCount,
					Text::_('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS_HIGH'));
			} elseif ($failedCount > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS', 'warning', (string) $failedCount,
					Text::_('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS_SOME'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_FAILED_LOGINS', 'ok', (string) $failedCount, '');
			}
		}


		// 9) Extensions with available updates (core + third party)
		$updCount = 0;

		$extensionList = $precomputedExtensions ?? self::getInstalledExtensions(true);

		foreach ($extensionList as $ext) {
			if ($ext->has_update) {
				$updCount++;
			}
		}

		$add('COM_FGSYSTEMREPORT_SEC_EXT_UPDATES', $updCount > 0 ? 'danger' : 'ok',
			(string) $updCount,
			$updCount > 0 ? Text::_('COM_FGSYSTEMREPORT_SEC_EXT_UPDATES_PENDING') : '');

		// 9b) Backup status (Akeeba Backup, if installed)
		$backupStatus = self::checkBackupStatus();

		if ($backupStatus === null) {
			$add('COM_FGSYSTEMREPORT_SEC_BACKUP', 'info', Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_NOT_DETECTED'),
				Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_NOT_DETECTED_NOTE'));
		} elseif ($backupStatus->lastBackupTimestamp === null) {
			$add('COM_FGSYSTEMREPORT_SEC_BACKUP', 'danger', Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_NEVER'),
				Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_NEVER_NOTE'));
		} else {
			$daysAgo = (int) floor((time() - $backupStatus->lastBackupTimestamp) / 86400);
			$backupValue = date('Y-m-d', $backupStatus->lastBackupTimestamp) . ' (' . $daysAgo . ' '
				. Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_DAYS_AGO') . ')';

			if ($daysAgo > 14) {
				$add('COM_FGSYSTEMREPORT_SEC_BACKUP', 'danger', $backupValue,
					Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_STALE'));
			} elseif ($daysAgo > 7) {
				$add('COM_FGSYSTEMREPORT_SEC_BACKUP', 'warning', $backupValue,
					Text::_('COM_FGSYSTEMREPORT_SEC_BACKUP_STALE'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_BACKUP', 'ok', $backupValue, '');
			}
		}

		// 10) Multi-factor authentication - real usage, not just plugin
		// count. A plugin being enabled says nothing about whether anyone
		// actually configured MFA; a Super User with no row in
		// #__user_mfa is a concrete, actionable finding.
		$mfaEnabled = (int) $db->setQuery(
			"SELECT COUNT(*) FROM #__extensions WHERE type = 'plugin'"
			. " AND folder = 'multifactorauth' AND enabled = 1"
		)->loadResult();

		if (!$mfaEnabled) {
			$add('COM_FGSYSTEMREPORT_SEC_MFA', 'warning', '0', Text::_('COM_FGSYSTEMREPORT_SEC_MFA_NONE'));
		} else {
			$superUserIds = array_map(static function ($su) {
				return (int) $su->id;
			}, $superUsers);

			$superUsersWithoutMfa = 0;

			if (!empty($superUserIds)) {
				try {
					$idsWithMfa = $db->setQuery(
						'SELECT DISTINCT user_id FROM ' . $db->quoteName('#__user_mfa')
						. ' WHERE method <> ' . $db->quote('backupcodes')
						. ' AND user_id IN (' . implode(',', $superUserIds) . ')'
					)->loadColumn() ?: [];

					$superUsersWithoutMfa = count(array_diff($superUserIds, $idsWithMfa));
				} catch (\Throwable $e) {
					$superUsersWithoutMfa = -1; // table missing or query failed - can't tell
				}
			}

			if ($superUsersWithoutMfa < 0) {
				$add('COM_FGSYSTEMREPORT_SEC_MFA', 'info', Text::_('JNONE'),
					Text::_('COM_FGSYSTEMREPORT_SEC_MFA_CHECK_FAILED'));
			} elseif ($superUsersWithoutMfa > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_MFA', 'danger', (string) $superUsersWithoutMfa,
					Text::_('COM_FGSYSTEMREPORT_SEC_MFA_SUPERUSERS_MISSING'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_MFA', 'ok', (string) count($superUserIds), '');
			}
		}

		// 11) Database prefix
		$prefix = $db->getPrefix();
		$add('COM_FGSYSTEMREPORT_SEC_DB_PREFIX', $prefix === 'jos_' ? 'warning' : 'ok',
			$prefix,
			$prefix === 'jos_' ? Text::_('COM_FGSYSTEMREPORT_SEC_DB_PREFIX_DEFAULT') : '');

		// 12) Extensions with no update site at all, or one that's disabled
		// - these silently go stale since Joomla has no way to ever notify
		// about updates for them, and an abandoned/unmaintained extension
		// is a common entry point.
		// Only extensions that can have their own update site: not Joomla core
		// (ids below 10000) and not members of a package (the package carries
		// the update site for its children).
		$noUpdateSiteNames = [];
		$orphanNames       = [];
		$noUpdateSiteCount = 0;

		try {
			$extRows = (array) $db->setQuery(
				"SELECT e.extension_id, e.type, e.element, e.folder, e.client_id, e.package_id, e.protected, e.manifest_cache,"
				. " (SELECT COUNT(*) FROM #__update_sites_extensions use_"
				. "   INNER JOIN #__update_sites us ON us.update_site_id = use_.update_site_id"
				. "   WHERE use_.extension_id = e.extension_id AND us.enabled = 1) AS active_sites"
				. " FROM #__extensions e"
				. " WHERE e.type IN ('plugin', 'component', 'module', 'template', 'library', 'package')"
				. " AND e.locked = 0 AND e.extension_id >= 10000"
				. " ORDER BY e.element"
			)->loadObjectList();

			$base = static function (object $r): array {
				$client = (int) $r->client_id === 1 ? JPATH_ADMINISTRATOR : JPATH_ROOT;

				switch ($r->type) {
					case 'plugin':
						return [JPATH_ROOT . '/plugins/' . $r->folder . '/' . $r->element];
					case 'component':
						return [JPATH_ADMINISTRATOR . '/components/' . $r->element, JPATH_ROOT . '/components/' . $r->element];
					case 'module':
						return [$client . '/modules/' . $r->element];
					case 'template':
						return [$client . '/templates/' . $r->element];
					case 'library':
						return [JPATH_ROOT . '/libraries/' . $r->element];
					default:
						return [];
				}
			};

			foreach ($extRows as $r) {
				// Core extensions added by a later Joomla release get ids >= 10000 on
				// upgraded sites, so the id alone does not tell them from third-party ones
				if (self::isCoreExtension((string) $r->manifest_cache, (int) $r->protected)) {
					continue;
				}

				$label = $r->type === 'plugin' ? 'plg_' . $r->folder . '_' . $r->element : $r->element;
				$dirs  = $base($r);

				if ($dirs) {
					$exists = false;

					foreach ($dirs as $d) {
						if (is_dir($d)) {
							$exists = true;
							break;
						}
					}

					if (!$exists) {
						$orphanNames[] = $label;
						continue;
					}
				}

				if ((int) $r->active_sites === 0 && (int) $r->package_id === 0) {
					$noUpdateSiteCount++;

					if (count($noUpdateSiteNames) < 12) {
						$noUpdateSiteNames[] = $label;
					}
				}
			}
		} catch (\Throwable $e) {
			$noUpdateSiteCount = -1;
		}

		if ($noUpdateSiteCount < 0) {
			$add('COM_FGSYSTEMREPORT_SEC_NO_UPDATE_SITE', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_NO_UPDATE_SITE_CHECK_FAILED'));
		} elseif ($noUpdateSiteCount > 0) {
			$add('COM_FGSYSTEMREPORT_SEC_NO_UPDATE_SITE', 'warning', (string) $noUpdateSiteCount,
				Text::_('COM_FGSYSTEMREPORT_SEC_NO_UPDATE_SITE_FOUND') . ' ' . implode(', ', $noUpdateSiteNames)
				. ($noUpdateSiteCount > count($noUpdateSiteNames) ? ', ...' : ''));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_NO_UPDATE_SITE', 'ok', '0', '');
		}

		// 12a) Published menu items whose article or category is gone, trashed or
		// unpublished: the visitor gets a 404 or an empty page. Database only.
		try {
			$menuItems = (array) $db->setQuery(
				$db->getQuery(true)->select(['id', 'title', 'link'])->from($db->quoteName('#__menu'))
					->where($db->quoteName('client_id') . ' = 0')
					->where($db->quoteName('published') . ' = 1')
					->where($db->quoteName('type') . ' = ' . $db->quote('component'))
					->where($db->quoteName('link') . ' LIKE ' . $db->quote('index.php?option=com_content%')),
				0,
				5000
			)->loadAssocList();

			$wanted = ['article' => [], 'category' => []];

			foreach ($menuItems as $mi) {
				$t = MenuTargetHelper::parseTarget((string) $mi['link']);

				if ($t !== null) {
					$wanted[$t['type']][$t['id']] = true;
				}
			}

			$states = ['article' => [], 'category' => []];

			foreach (['article' => ['#__content', 'state', ''], 'category' => ['#__categories', 'published', 'com_content']] as $type => [$table, $col, $ext]) {
				foreach (array_chunk(array_keys($wanted[$type]), 500) as $ids) {
					$q = $db->getQuery(true)->select([$db->quoteName('id'), $db->quoteName($col)])->from($db->quoteName($table))
						->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $ids)) . ')');

					if ($ext !== '') {
						$q->where($db->quoteName('extension') . ' = ' . $db->quote($ext));
					}

					foreach ((array) $db->setQuery($q)->loadAssocList() as $r) {
						$states[$type][(int) $r['id']] = (int) $r[$col];
					}
				}
			}

			$bad = MenuTargetHelper::findProblems($menuItems, $states['article'], $states['category']);

			if ($bad) {
				$lines = [];

				foreach (array_slice($bad, 0, 8) as $b) {
					$lines[] = Text::sprintf('COM_FGSYSTEMREPORT_SEC_MENU_TARGETS_' . strtoupper($b['reason']), $b['title'], $b['menu'], $b['target']);
				}

				$add('COM_FGSYSTEMREPORT_SEC_MENU_TARGETS', 'warning', (string) count($bad),
					Text::_('COM_FGSYSTEMREPORT_SEC_MENU_TARGETS_FOUND') . ' ' . implode('; ', $lines) . (count($bad) > 8 ? '; ...' : ''));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_MENU_TARGETS', 'ok', '0', '');
			}
		} catch (\Throwable $e) {
			// A table is missing or the query failed: leave the row out.
		}

		// 12b) Extension records whose files are gone (uninstalled by deleting
		// the folder, renamed, or a failed install): they clutter the Manage
		// list and can hide a half-removed extension.
		if ($noUpdateSiteCount >= 0) {
			if ($orphanNames) {
				$add('COM_FGSYSTEMREPORT_SEC_ORPHAN_EXT', 'warning', (string) count($orphanNames),
					Text::_('COM_FGSYSTEMREPORT_SEC_ORPHAN_EXT_FOUND') . ' ' . implode(', ', array_slice($orphanNames, 0, 12))
					. (count($orphanNames) > 12 ? ', ...' : ''));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_ORPHAN_EXT', 'ok', '0', '');
			}
		}

		// 13) Writable directory permissions and exposed directory listing
		// for the folders that most commonly get left wide open:
		// tmp, logs, images, cache.
		$dirIssues = [];
		$checkDirs = ['tmp', 'logs', 'images', 'cache'];

		foreach ($checkDirs as $dirName) {
			$fullPath = JPATH_ROOT . '/' . $dirName;

			if (!is_dir($fullPath)) {
				continue;
			}

			$perms = @fileperms($fullPath);

			if ($perms !== false && ($perms & 0002)) {
				// world-writable (the "other" write bit is set)
				$dirIssues[] = $dirName . ' (' . Text::_('COM_FGSYSTEMREPORT_SEC_DIR_WORLD_WRITABLE') . ')';
			}
		}

		$exposedDirs = self::checkExposedDirectoryListing(['tmp', 'logs']);

		foreach ($exposedDirs as $exposedDir) {
			$dirIssues[] = $exposedDir . ' (' . Text::_('COM_FGSYSTEMREPORT_SEC_DIR_LISTING_EXPOSED') . ')';
		}

		if (!empty($dirIssues)) {
			$add('COM_FGSYSTEMREPORT_SEC_DIR_PERMISSIONS', 'warning', (string) count($dirIssues),
				implode(', ', $dirIssues));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_DIR_PERMISSIONS', 'ok', Text::_('JNONE'), '');
		}

		// 14) PHP settings that matter for security and are free to check
		// (no network calls, just ini_get()).
		$phpIssues = [];

		if (filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN)) {
			$phpIssues[] = 'display_errors=On';
		}

		if (filter_var(ini_get('expose_php'), FILTER_VALIDATE_BOOLEAN)) {
			$phpIssues[] = 'expose_php=On';
		}

		if (HardeningHelper::iniOn(ini_get('allow_url_include'))) {
			$phpIssues[] = 'allow_url_include=On';
		}

		$add('COM_FGSYSTEMREPORT_SEC_PHP_SETTINGS', empty($phpIssues) ? 'ok' : 'warning',
			empty($phpIssues) ? Text::_('JNONE') : implode(', ', $phpIssues),
			empty($phpIssues) ? '' : Text::_('COM_FGSYSTEMREPORT_SEC_PHP_SETTINGS_NOTE'));

		$add('COM_FGSYSTEMREPORT_SEC_PHP_LIMITS', 'info',
			sprintf(
				'memory_limit=%s, max_execution_time=%ss, upload_max_filesize=%s, open_basedir=%s',
				ini_get('memory_limit') ?: '?',
				ini_get('max_execution_time') ?: '?',
				ini_get('upload_max_filesize') ?: '?',
				ini_get('open_basedir') !== '' ? Text::_('JYES') : Text::_('JNO')
			), '');

		// 14b) Functions that run programs on the server (informational)
		$execOn = HardeningHelper::enabledExecFunctions((string) ini_get('disable_functions'));
		$add('COM_FGSYSTEMREPORT_SEC_EXEC_FUNCTIONS', 'info',
			$execOn ? Text::sprintf('COM_FGSYSTEMREPORT_SEC_EXEC_FUNCTIONS_ON', count($execOn), count(HardeningHelper::EXEC_FUNCTIONS)) : Text::_('COM_FGSYSTEMREPORT_SEC_EXEC_FUNCTIONS_OFF'),
			$execOn ? Text::sprintf('COM_FGSYSTEMREPORT_SEC_EXEC_FUNCTIONS_NOTE', implode(', ', $execOn)) : '');

		// 14c) Free disk space of the volume the site is on
		$diskFree  = @disk_free_space(JPATH_ROOT);
		$diskTotal = @disk_total_space(JPATH_ROOT);
		$disk      = HardeningHelper::diskStatus($diskFree, $diskTotal);

		if ($disk !== null) {
			// With a hosting quota entered, a healthy figure for the whole volume says
			// nothing about the account (it is shared with other customers): show it as
			// information only. A really low figure stays a warning.
			$quotaSet = (int) \Joomla\CMS\Component\ComponentHelper::getParams('com_fgsystemreport')->get('hosting_quota_mb', 0) > 0;
			$okShared = $disk['status'] === 'ok' && $quotaSet;
			$add('COM_FGSYSTEMREPORT_SEC_DISK_FREE', $okShared ? 'info' : $disk['status'],
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_DISK_FREE_VALUE', \Joomla\CMS\HTML\HTMLHelper::_('number.bytes', (int) $diskFree), $disk['percent']),
				$okShared ? Text::_('COM_FGSYSTEMREPORT_SEC_DISK_FREE_SHARED') : ($disk['status'] === 'ok' ? '' : Text::_('COM_FGSYSTEMREPORT_SEC_DISK_FREE_NOTE')));
		}

		// 14d) Hosting quota (cannot be read from PHP, so it is entered in the options)
		// and a real write test of the folders Joomla must write to.
		$params   = \Joomla\CMS\Component\ComponentHelper::getParams('com_fgsystemreport');
		$quotaMb  = max(0, (int) $params->get('hosting_quota_mb', 0));
		$otherMb  = max(0, (int) $params->get('hosting_quota_other_mb', 0));
		$lastScan = $quotaMb > 0 ? DiskHistoryHelper::latestAny() : null;

		if ($quotaMb <= 0) {
			$add('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA', 'info', Text::_('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_NOT_SET_VALUE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_NOT_SET'));
		} elseif ($lastScan === null) {
			$add('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA', 'info', Text::_('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_NO_SCAN_VALUE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_NO_SCAN'));
		} else {
			$leftOut   = $lastScan->excluded === null ? 0 : (int) $lastScan->excluded;
			$usedBytes = (int) $lastScan->total + $leftOut + $otherMb * 1048576;
			$q         = HardeningHelper::quotaStatus($usedBytes, $quotaMb);
			$note      = Text::sprintf('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_BASIS',
				\Joomla\CMS\HTML\HTMLHelper::_('date', $lastScan->scanned_at, 'Y-m-d H:i'),
				\Joomla\CMS\HTML\HTMLHelper::_('number.bytes', (int) $lastScan->total),
				\Joomla\CMS\HTML\HTMLHelper::_('number.bytes', $leftOut),
				\Joomla\CMS\HTML\HTMLHelper::_('number.bytes', $otherMb * 1048576));

			if ($lastScan->excluded === null) {
				$note .= ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_RESCAN');
			}

			if ($q['status'] !== 'ok') {
				$note = Text::_('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_HIGH') . ' ' . $note;
			}

			$add('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA', $q['status'],
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_HOSTING_QUOTA_VALUE',
					\Joomla\CMS\HTML\HTMLHelper::_('number.bytes', $usedBytes),
					\Joomla\CMS\HTML\HTMLHelper::_('number.bytes', $quotaMb * 1048576), $q['percent']),
				$note);
		}

		$writeFailed = [];

		foreach (['tmp' => (string) $app->get('tmp_path', JPATH_ROOT . '/tmp'), 'logs' => (string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs')] as $label => $dir) {
			$why = HardeningHelper::writeTest($dir);

			if ($why !== '') {
				$writeFailed[] = $label . ' (' . $why . ')';
			}
		}

		if ($writeFailed) {
			$add('COM_FGSYSTEMREPORT_SEC_WRITE_TEST', 'danger', (string) count($writeFailed),
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_WRITE_TEST_FAIL', implode(', ', $writeFailed)));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_WRITE_TEST', 'ok', Text::_('JYES'), '');
		}

		// 15) configuration.php: secret entropy/length, session handler,
		// mailer type, offline status, SEF without .htaccess
		$configIssues = [];
		$secret       = (string) $app->get('secret', '');

		if (strlen($secret) < 16) {
			$configIssues[] = Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_SECRET_SHORT');
		} elseif (preg_match('/^(.)\1*$/', $secret) || count(array_unique(str_split($secret))) < 8) {
			// all-same-character or very low character variety - a weak
			// secret even if it happens to be long
			$configIssues[] = Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_SECRET_WEAK');
		}

		if ((int) $app->get('offline', 0) === 1) {
			$configIssues[] = Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_OFFLINE');
		}

		$mailer = (string) $app->get('mailer', 'mail');

		if ($mailer === 'mail') {
			$configIssues[] = Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_MAILER_PHPMAIL');
		}

		if ((int) $app->get('sef_rewrite', 0) === 1 && !is_file(JPATH_ROOT . '/.htaccess')) {
			$configIssues[] = Text::_('COM_FGSYSTEMREPORT_SEC_CONFIG_SEF_NO_HTACCESS');
		}

		if (!empty($configIssues)) {
			$add('COM_FGSYSTEMREPORT_SEC_CONFIG', 'warning', (string) count($configIssues),
				implode('; ', $configIssues));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_CONFIG', 'ok', Text::_('JNONE'), '');
		}

		// 16) Known vulnerable extensions (Joomla Vulnerable Extensions List).
		// The list names an extension only in free text, so VelMatcher reduces
		// names to keys and reads the version range out of the title. A
		// version that is inside a listed range is a finding; a listing that
		// cannot be compared (no version in the title) goes to a separate
		// "review" check, so accepting that does not hide a real hit.
		try {
			$vel = self::velItems();

			if (!$vel['ok']) {
				$add('COM_FGSYSTEMREPORT_SEC_VEL', 'info', Text::_('JNONE'),
					Text::_('COM_FGSYSTEMREPORT_SEC_VEL_CHECK_FAILED'));
			} else {
				$matcher  = new VelMatcher($vel['items']);
				$affected = [];
				$review   = [];
				$likely   = false;

				foreach ($extensionList as $ext) {
					if (!empty($ext->is_official) || !empty($ext->locked)) {
						continue;
					}

					$names = array_values(array_unique(array_filter(
						[(string) $ext->element, (string) ($ext->display_name ?? ''), (string) ($ext->name ?? '')],
						static fn ($n) => $n !== ''
					)));
					$label = (string) ($ext->display_name ?? $ext->element);

					foreach ($matcher->match($names, (string) ($ext->installed_version ?? '')) as $hit) {
						$fix = $hit['fix'] === '' ? Text::_('COM_FGSYSTEMREPORT_SEC_VEL_NOFIX')
							: (strpos($hit['fix'], '>') === 0
								? Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_FIX_NEWER', substr($hit['fix'], 1))
								: Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_FIX_IN', $hit['fix']));

						if ($hit['state'] === 'affected') {
							$affected[$hit['id']] = Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_ENTRY', $label,
								(string) ($ext->installed_version ?? '-'), $hit['id'], $hit['title'], $fix);
							$likely = $likely || $hit['confidence'] === 'likely';
						} else {
							$review[$hit['id']] = $label . ' ' . (string) ($ext->installed_version ?? '-')
								. ' (VEL #' . $hit['id'] . ': ' . $hit['title'] . ')';
						}
					}
				}

				$more = static fn (array $list): string => implode('; ', array_slice($list, 0, 6))
					. (count($list) > 6 ? ' ' . Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_MORE', count($list) - 6) : '');
				$stale = $vel['stale']
					? ' ' . Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_STALE', gmdate('Y-m-d H:i', (int) $vel['fetched']) . ' UTC')
					: '';

				if ($affected) {
					$add('COM_FGSYSTEMREPORT_SEC_VEL', $likely ? 'danger' : 'warning', (string) count($affected),
						Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_AFFECTED', $more(array_values($affected))) . $stale);
				} else {
					$add('COM_FGSYSTEMREPORT_SEC_VEL', 'ok', Text::_('JNONE'), trim($stale));
				}

				if ($review) {
					$add('COM_FGSYSTEMREPORT_SEC_VEL_REVIEW', 'warning', (string) count($review),
						Text::sprintf('COM_FGSYSTEMREPORT_SEC_VEL_REVIEW_FOUND', $more(array_values($review))));
				} else {
					$add('COM_FGSYSTEMREPORT_SEC_VEL_REVIEW', 'ok', Text::_('JNONE'), '');
				}
			}
		} catch (\Throwable $e) {
			$add('COM_FGSYSTEMREPORT_SEC_VEL', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_VEL_CHECK_FAILED'));
		}

		// 17) Bloated database tables - common on neglected sites and a
		// good argument for a maintenance service.
		try {
			$bloatTables = ['#__action_logs', '#__session', '#__finder_links', '#__finder_links_terms'];
			$bloatFindings = [];

			foreach ($bloatTables as $bloatTable) {
				$realTable = $db->replacePrefix($bloatTable);
				$countResult = $db->setQuery(
					'SELECT COUNT(*) FROM ' . $db->quoteName($bloatTable)
				)->loadResult();

				$rowCount = (int) $countResult;

				if ($rowCount > 50000) {
					$bloatFindings[] = $realTable . ' (' . number_format($rowCount) . ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_DB_ROWS') . ')';
				}
			}
		} catch (\Throwable $e) {
			$bloatFindings = null;
		}

		if ($bloatFindings === null) {
			$add('COM_FGSYSTEMREPORT_SEC_DB_BLOAT', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_DB_BLOAT_CHECK_FAILED'));
		} elseif (!empty($bloatFindings)) {
			$add('COM_FGSYSTEMREPORT_SEC_DB_BLOAT', 'warning', (string) count($bloatFindings),
				implode(', ', $bloatFindings));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_DB_BLOAT', 'ok', Text::_('JNONE'), '');
		}

		// 18) "Behaviour - Backward Compatibility" plugin status - relevant
		// when preparing for Joomla 6/7, since some old API only still
		// works because this plugin is bridging it.
		// The elements are "compat" (Joomla 5) and "compat6" (Joomla 5.4 and 6);
		// there is no "backcompat" plugin.
		$backCompatOn = HardeningHelper::enabledPlugins((array) $db->setQuery(
			"SELECT element, enabled FROM #__extensions WHERE type = 'plugin'"
			. " AND folder = 'behaviour' AND element IN ('compat', 'compat6')"
		)->loadAssocList());

		$add('COM_FGSYSTEMREPORT_SEC_BACKCOMPAT', $backCompatOn ? 'warning' : 'ok',
			$backCompatOn ? implode(', ', $backCompatOn) : Text::_('JNO'),
			$backCompatOn ? Text::_('COM_FGSYSTEMREPORT_SEC_BACKCOMPAT_ENABLED') : '');

		// 18b) API authentication with a password (Basic) - a password travels with
		// every request; the token plugin is the safer way to call the Joomla API.
		$apiBasicOn = in_array('basic', HardeningHelper::enabledPlugins((array) $db->setQuery(
			"SELECT element, enabled FROM #__extensions WHERE type = 'plugin'"
			. " AND folder = 'api-authentication' AND element = 'basic'"
		)->loadAssocList()), true);

		$add('COM_FGSYSTEMREPORT_SEC_API_BASIC_AUTH', $apiBasicOn ? 'warning' : 'ok',
			$apiBasicOn ? Text::_('JYES') : Text::_('JNO'),
			$apiBasicOn ? Text::_('COM_FGSYSTEMREPORT_SEC_API_BASIC_AUTH_ON') : '');

		// 18c) "Log almost everything" writes a very large volume of log entries
		if ((int) $app->get('log_everything', 0) === 1) {
			$add('COM_FGSYSTEMREPORT_SEC_LOG_EVERYTHING', 'warning', Text::_('JYES'),
				Text::_('COM_FGSYSTEMREPORT_SEC_LOG_EVERYTHING_ON'));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_LOG_EVERYTHING', 'ok', Text::_('JNO'), '');
		}

		// 19) PHP/DB clock skew - a desynced server and database clock is
		// a subtle, hard-to-diagnose source of bugs (premature or late
		// session expiry, mistimed scheduled tasks, cache invalidation).
		// time() and the database's epoch (MySQL/MariaDB UNIX_TIMESTAMP(),
		// PostgreSQL EXTRACT(EPOCH ...)) are both seconds since 1970 UTC, so
		// the comparison does not depend on any configured timezone.
		// (Before 1.13.33 UNIX_TIMESTAMP(UTC_TIMESTAMP()) was used, which
		// reads a UTC value as local time and reported exactly the timezone
		// offset when the server timezone was not UTC.)
		$isMysqlFamily = stripos((string) $dbType, 'mysql') !== false || stripos((string) $dbType, 'maria') !== false;

		try {
			// MySQL/MariaDB: current epoch; PostgreSQL: epoch of now()
			$clockSql       = $isMysqlFamily ? 'SELECT UNIX_TIMESTAMP() AS ts' : 'SELECT CAST(EXTRACT(EPOCH FROM NOW()) AS BIGINT) AS ts';
			$dbUtcTimestamp = (int) $db->setQuery($clockSql)->loadResult();
			$skewSeconds    = abs(time() - $dbUtcTimestamp);
		} catch (\Throwable $e) {
			$skewSeconds = null;
		}

		$phpTz = date_default_timezone_get();
		$dbTz  = '?';

		try {
			if ($isMysqlFamily) {
				$dbTzRow = $db->setQuery("SHOW VARIABLES LIKE 'time_zone'")->loadObject();
				$dbTz    = $dbTzRow->Value ?? '?';
			} else {
				$dbTz = (string) $db->setQuery('SHOW TIME ZONE')->loadResult() ?: '?';
			}
		} catch (\Throwable $e) {
			// leave '?'
		}

		$tzNote   = Text::sprintf('COM_FGSYSTEMREPORT_SEC_CLOCK_SKEW_TZ', $phpTz, $dbTz);

		if ($skewSeconds === null) {
			$add('COM_FGSYSTEMREPORT_SEC_CLOCK_SKEW', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_CLOCK_SKEW_CHECK_FAILED'));
		} elseif ($skewSeconds > 300) {
			$add('COM_FGSYSTEMREPORT_SEC_CLOCK_SKEW', 'danger', $skewSeconds . 's', $tzNote);
		} elseif ($skewSeconds > 60) {
			$add('COM_FGSYSTEMREPORT_SEC_CLOCK_SKEW', 'warning', $skewSeconds . 's', $tzNote);
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_CLOCK_SKEW', 'ok', $skewSeconds . 's', $tzNote);
		}

		// 20) flock() reliability - unreliable file locking (common on
		// certain NFS-mounted or clustered hosting setups) can silently
		// break Joomla's own file-based cache/session locking without any
		// obvious error.
		try {
			$lockTestFile = rtrim($app->get('tmp_path'), '/') . '/jc_flock_test_' . uniqid() . '.tmp';
			$flockOk      = false;
			$handle       = @fopen($lockTestFile, 'c');

			if ($handle !== false) {
				if (@flock($handle, LOCK_EX)) {
					$flockOk = true;
					@flock($handle, LOCK_UN);
				}

				fclose($handle);
				@unlink($lockTestFile);
			}
		} catch (\Throwable $e) {
			$flockOk = null;
		}

		if ($flockOk === null) {
			$add('COM_FGSYSTEMREPORT_SEC_FLOCK', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_FLOCK_CHECK_FAILED'));
		} elseif (!$flockOk) {
			$add('COM_FGSYSTEMREPORT_SEC_FLOCK', 'warning', Text::_('JNO'),
				Text::_('COM_FGSYSTEMREPORT_SEC_FLOCK_UNRELIABLE'));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_FLOCK', 'ok', Text::_('JYES'), '');
		}

		// 21) External (public) IP address - informational, handy when
		// telling a client "whitelist this IP" for something (SMTP relay,
		// firewall, third-party API access). A single lightweight request
		// to a well-known IP-echo service, same defensive pattern
		// (short timeout, graceful failure) as the other network checks.
		$externalIp = null;

		if (function_exists('curl_init')) {
			try {
				$ch = curl_init('https://api.ipify.org');
				curl_setopt_array($ch, [
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_TIMEOUT        => 3,
					CURLOPT_CONNECTTIMEOUT => 2,
					CURLOPT_SSL_VERIFYPEER => true,
				]);
				$result   = curl_exec($ch);
				$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
				curl_close($ch);

				if ($httpCode === 200 && $result !== false && filter_var(trim((string) $result), FILTER_VALIDATE_IP)) {
					$externalIp = trim($result);
				}
			} catch (\Throwable $e) {
				$externalIp = null;
			}
		}

		if ($externalIp !== null) {
			$add('COM_FGSYSTEMREPORT_SEC_EXTERNAL_IP', 'info', $externalIp, '');
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_EXTERNAL_IP', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_EXTERNAL_IP_CHECK_FAILED'));
		}

		// 22) MySQL sql_mode - specifically whether strict mode is active.
		// Without STRICT_TRANS_TABLES/STRICT_ALL_TABLES, MySQL silently
		// truncates or coerces invalid data instead of raising an error -
		// a subtle, hard-to-trace source of data integrity bugs.
		if (!$isMysqlFamily) {
			// sql_mode is a MySQL/MariaDB concept: nothing to check on other servers
			$sqlMode = '';
		} else {
		try {
			$sqlModeRow = $db->setQuery('SELECT @@SESSION.sql_mode AS mode')->loadResult();
			$sqlMode    = (string) $sqlModeRow;
			$hasStrict  = stripos($sqlMode, 'STRICT_TRANS_TABLES') !== false
				|| stripos($sqlMode, 'STRICT_ALL_TABLES') !== false;
		} catch (\Throwable $e) {
			$sqlMode   = null;
			$hasStrict = null;
		}
		}

		if (!$isMysqlFamily) {
			// no sql_mode check outside MySQL/MariaDB
		} elseif ($sqlMode === null) {
			$add('COM_FGSYSTEMREPORT_SEC_SQL_MODE', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_SQL_MODE_CHECK_FAILED'));
		} elseif (!$hasStrict) {
			$add('COM_FGSYSTEMREPORT_SEC_SQL_MODE', 'warning', $sqlMode !== '' ? $sqlMode : Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_SQL_MODE_NOT_STRICT'));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_SQL_MODE', 'ok', $sqlMode, '');
		}

		// 23) "System - Cache" plugin status. Full-page caching of this
		// kind has a real history of cross-user data leakage when used
		// carelessly on pages with per-user content (cached output served
		// to the wrong visitor) - worth flagging as something to verify
		// is configured correctly, not a guaranteed problem on its own.
		$sysCacheEnabled = (int) $db->setQuery(
			"SELECT COUNT(*) FROM #__extensions WHERE type = 'plugin'"
			. " AND folder = 'system' AND element = 'cache' AND enabled = 1"
		)->loadResult();

		$add('COM_FGSYSTEMREPORT_SEC_SYSTEM_CACHE', $sysCacheEnabled ? 'warning' : 'ok',
			$sysCacheEnabled ? Text::_('JYES') : Text::_('JNO'),
			$sysCacheEnabled ? Text::_('COM_FGSYSTEMREPORT_SEC_SYSTEM_CACHE_ENABLED') : '');

		// 24) Folder permissions: world-writable folders are dangerous;
		// folders Joomla must write to (cache, tmp, logs, images) being
		// missing or read-only breaks features.
		$perm     = SiteHealthHelper::folderPermissions();
		$world    = [];
		$problems = [];

		foreach ($perm as $r) {
			$txt = $r['name'] . ($r['perm'] !== '' ? ' (' . $r['perm'] . ')' : '');

			if ($r['problem'] === 'world') {
				$world[] = $txt;
			} elseif ($r['problem'] !== '') {
				$problems[] = $txt;
			}
		}

		$permValue = (count($perm) - count($world) - count($problems)) . '/' . count($perm);

		if ($world) {
			$add('COM_FGSYSTEMREPORT_SEC_FOLDER_PERMS', 'danger', $permValue,
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_FOLDER_PERMS_WORLD', implode(', ', $world)));
		} elseif ($problems) {
			$add('COM_FGSYSTEMREPORT_SEC_FOLDER_PERMS', 'warning', $permValue,
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_FOLDER_PERMS_PROBLEM', implode(', ', $problems)));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_FOLDER_PERMS', 'ok', $permValue, '');
		}

		// 24b) Files and folders other server users can change, and setuid files
		$scan = PermissionScanHelper::scan(JPATH_ROOT);

		if ($scan !== null) {
			$c     = $scan['counts'];
			$ex    = $scan['examples'];
			$notes = [];

			foreach (['world_php' => 'PHP', 'world_file' => 'FILES', 'world_dir' => 'DIRS', 'special' => 'SPECIAL'] as $kind => $suffix) {
				if ($c[$kind] > 0) {
					$notes[] = Text::sprintf('COM_FGSYSTEMREPORT_SEC_PERMS_SCAN_' . $suffix, $c[$kind], implode(', ', $ex[$kind]));
				}
			}

			$total = array_sum($c);
			$tail  = $scan['complete'] ? '' : ' ' . Text::sprintf('COM_FGSYSTEMREPORT_SEC_PERMS_SCAN_PARTIAL', $scan['scanned']);

			if ($c['world_php'] > 0 || $c['special'] > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_PERMS_SCAN', 'danger', (string) $total, implode(' ', $notes) . $tail);
			} elseif ($total > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_PERMS_SCAN', 'warning', (string) $total, implode(' ', $notes) . $tail);
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_PERMS_SCAN', 'ok', Text::_('JNONE'), trim($tail));
			}
		}

		// 24c) Extra layer in front of /administrator, as far as .htaccess shows it
		$readHt = static function (string $file): string {
			return is_file($file) && is_readable($file) ? (string) @file_get_contents($file, false, null, 0, 262144) : '';
		};
		$layers = HardeningHelper::backendProtection($readHt(JPATH_ADMINISTRATOR . '/.htaccess'), $readHt(JPATH_ROOT . '/.htaccess'));

		if ($layers) {
			$names = array_map(static fn ($l) => Text::_('COM_FGSYSTEMREPORT_SEC_BACKEND_PROTECTION_' . strtoupper($l)), $layers);
			$add('COM_FGSYSTEMREPORT_SEC_BACKEND_PROTECTION', 'ok', implode(' + ', $names), '');
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_BACKEND_PROTECTION', 'info', Text::_('JNO'),
				Text::_('COM_FGSYSTEMREPORT_SEC_BACKEND_PROTECTION_NONE'));
		}

		// 25) Orphaned rows in the assets table (parent no longer exists).
		$orphans = SiteHealthHelper::orphanAssets();

		if ($orphans === null) {
			$add('COM_FGSYSTEMREPORT_SEC_ORPHAN_ASSETS', 'info', Text::_('JNONE'),
				Text::_('COM_FGSYSTEMREPORT_SEC_ORPHAN_ASSETS_CHECK_FAILED'));
		} elseif ($orphans > 0) {
			$add('COM_FGSYSTEMREPORT_SEC_ORPHAN_ASSETS', 'warning', (string) $orphans,
				Text::sprintf('COM_FGSYSTEMREPORT_SEC_ORPHAN_ASSETS_FOUND', $orphans));
		} else {
			$add('COM_FGSYSTEMREPORT_SEC_ORPHAN_ASSETS', 'ok', '0', '');
		}

		// 26) Mail DNS: SPF / DMARC / MX of the site's domain.
		$mail = ExtraChecksHelper::mailDns();

		if ($mail !== null) {
			$yn    = static fn (bool $b): string => Text::_($b ? 'JYES' : 'JNO');
			$value = Text::sprintf('COM_FGSYSTEMREPORT_SEC_MAIL_DNS_VALUE', $yn($mail['spf']), $yn($mail['dmarc']) . ($mail['policy'] !== '' ? ' (p=' . $mail['policy'] . ')' : ''), $yn($mail['mx']));
			$miss  = array_keys(array_filter(['SPF' => !$mail['spf'], 'DMARC' => !$mail['dmarc']]));

			if ($miss) {
				$add('COM_FGSYSTEMREPORT_SEC_MAIL_DNS', 'warning', $value,
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_MAIL_DNS_MISSING', implode(' + ', $miss), $mail['host']));
			} elseif (HardeningHelper::dmarcMonitorOnly($mail['policy'])) {
				// DMARC exists but only reports: a start, not protection (information, never lowers the score)
				$add('COM_FGSYSTEMREPORT_SEC_MAIL_DNS', 'info', $value, Text::sprintf('COM_FGSYSTEMREPORT_SEC_MAIL_DNS_MONITOR_ONLY', $mail['host']));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_MAIL_DNS', 'ok', $value, '');
			}
		}

		// 27) Scheduled tasks that stopped running.
		$overdue = ExtraChecksHelper::overdueTasks();

		if ($overdue !== null) {
			if ($overdue) {
				$add('COM_FGSYSTEMREPORT_SEC_SCHED', 'warning', (string) count($overdue),
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_SCHED_OVERDUE', count($overdue), implode(', ', $overdue)));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_SCHED', 'ok', Text::_('COM_FGSYSTEMREPORT_SEC_SCHED_ON_TIME'), '');
			}
		}

		// 28) OPcache
		$opc = ExtraChecksHelper::opcache();

		if ($opc === 'off') {
			$add('COM_FGSYSTEMREPORT_SEC_OPCACHE', 'warning', Text::_('JNO'), Text::_('COM_FGSYSTEMREPORT_SEC_OPCACHE_OFF'));
		} elseif ($opc === 'full') {
			$add('COM_FGSYSTEMREPORT_SEC_OPCACHE', 'warning', Text::_('JYES'), Text::_('COM_FGSYSTEMREPORT_SEC_OPCACHE_FULL'));
		} elseif ($opc === 'ok') {
			$add('COM_FGSYSTEMREPORT_SEC_OPCACHE', 'ok', Text::_('JYES'), '');
		}

		// 29) HSTS (informational: never lowers the score)
		$hsts = ExtraChecksHelper::hsts();

		if ($hsts !== null) {
			if ($hsts === '') {
				$add('COM_FGSYSTEMREPORT_SEC_HSTS', 'info', Text::_('JNO'), Text::_('COM_FGSYSTEMREPORT_SEC_HSTS_MISSING'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_HSTS', 'ok', $hsts, '');
			}
		}

		// 29b) Basic browser-hardening headers (same probe as HSTS)
		$home = ExtraChecksHelper::homeHeaders();

		if ($home !== null) {
			$missingHdr = ExtraChecksHelper::missingSecurityHeaders($home);

			if (!$missingHdr) {
				$add('COM_FGSYSTEMREPORT_SEC_HEADERS', 'ok', Text::_('JYES'), '');
			} else {
				// Only a missing Referrer-Policy is informational; no nosniff / framing protection is a warning
				$add('COM_FGSYSTEMREPORT_SEC_HEADERS', $missingHdr === ['Referrer-Policy'] ? 'info' : 'warning',
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_HEADERS_VALUE', 3 - count($missingHdr), 3),
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_HEADERS_MISSING', implode(', ', $missingHdr))
					. self::headerHints($missingHdr));
			}
		}

		// 29b2) Headers that name the software, and the optional Permissions-Policy
		if ($home !== null) {
			$fp = HardeningHelper::fingerprintHeaders($home);

			if (!$fp) {
				$add('COM_FGSYSTEMREPORT_SEC_FINGERPRINT', 'ok', Text::_('JNONE'), '');
			} else {
				$names = array_column($fp, 'name');
				$note  = Text::_('COM_FGSYSTEMREPORT_SEC_FINGERPRINT_NOTE');

				if (array_intersect($names, ['X-Content-Encoded-By', 'X-Generator']) && !self::pluginEnabled('system', 'fgremovegenerator')) {
					$note .= ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_FINGERPRINT_HINT_PLUGIN');
				}

				if (array_intersect($names, ['X-Powered-By', 'Server'])) {
					$note .= ' ' . Text::_('COM_FGSYSTEMREPORT_SEC_FINGERPRINT_HINT_SERVER');
				}

				$add('COM_FGSYSTEMREPORT_SEC_FINGERPRINT', HardeningHelper::fingerprintStatus($fp),
					implode(', ', array_map(static fn (array $f): string => $f['name'] . ': ' . $f['value'], $fp)), $note);
			}

			$add('COM_FGSYSTEMREPORT_SEC_PERMISSIONS_POLICY', HardeningHelper::hasPermissionsPolicy($home) ? 'ok' : 'info',
				HardeningHelper::hasPermissionsPolicy($home) ? Text::_('JYES') : Text::_('JNO'),
				HardeningHelper::hasPermissionsPolicy($home) ? '' : Text::_('COM_FGSYSTEMREPORT_SEC_PERMISSIONS_POLICY_MISSING'));
		}

		// 29c) Persistence directives in .htaccess / .user.ini / php.ini
		$pers = ExtraChecksHelper::checkPersistenceDirectives();

		if ($pers !== null) {
			if ($pers['count'] > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_PERSISTENCE', $pers['critical'] > 0 ? 'danger' : 'warning', (string) $pers['count'],
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_PERSISTENCE_FOUND', implode('; ', $pers['findings'])));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_PERSISTENCE', 'ok', '0',
					$pers['partial'] ? Text::_('COM_FGSYSTEMREPORT_SEC_PERSISTENCE_PARTIAL') : '');
			}
		}

		// 29d) Joomla settings that make attacks easier (registration, passwords,
		// uploads, text filters, admin names, action logs, update channel)
		foreach (ConfigAuditHelper::collect($superUsers ?? []) as $cfg) {
			$add($cfg['key'], $cfg['status'], $cfg['value'], $cfg['note']);
		}

		// 29e) Core files against the official package (result of the check started
		// from the Security page) and the files an attacker changes first
		$coreRow = CoreIntegrityHelper::securityRow();
		$add($coreRow['key'], $coreRow['status'], $coreRow['value'], $coreRow['note']);

		$critRow = CriticalFilesHelper::collect();

		$add($critRow['key'], $critRow['status'], $critRow['value'], $critRow['note']);

		// 30) PHP files under /images
		$php = ExtraChecksHelper::phpInImages();

		if ($php !== null) {
			if ($php['count'] > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_PHP_IN_IMAGES', 'danger', (string) $php['count'],
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_PHP_IN_IMAGES_FOUND', implode(', ', $php['files'])));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_PHP_IN_IMAGES', 'ok', '0',
					$php['partial'] ? Text::_('COM_FGSYSTEMREPORT_SEC_PHP_IN_IMAGES_PARTIAL') : '');
			}
		}

		// 31) Leftover files in the web root
		$left = ExtraChecksHelper::rootLeftovers();

		if ($left !== null) {
			$notes = [];

			if ($left['install']) {
				$notes[] = Text::_('COM_FGSYSTEMREPORT_SEC_LEFTOVERS_INSTALL');
			}

			if ($left['config']) {
				$notes[] = Text::sprintf('COM_FGSYSTEMREPORT_SEC_LEFTOVERS_CONFIG', implode(', ', $left['config']));
			}

			if ($left['backups']) {
				$notes[] = Text::sprintf('COM_FGSYSTEMREPORT_SEC_LEFTOVERS_BACKUPS', implode(', ', $left['backups']));
			}

			if ($left['tools']) {
				$notes[] = Text::sprintf('COM_FGSYSTEMREPORT_SEC_LEFTOVERS_TOOLS', implode(', ', $left['tools']));
			}

			$cnt = (int) $left['install'] + count($left['config']) + count($left['backups']) + count($left['tools']);

			if ($left['install'] || $left['config']) {
				$add('COM_FGSYSTEMREPORT_SEC_LEFTOVERS', 'danger', (string) $cnt, implode(' ', $notes));
			} elseif ($notes) {
				$add('COM_FGSYSTEMREPORT_SEC_LEFTOVERS', 'warning', (string) $cnt, implode(' ', $notes));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_LEFTOVERS', 'ok', '0', '');
			}
		}

		// 32) PHP fatal errors in the last 24 hours (from the error logs)
		$fatals = ErrorLogHelper::recentFatals();

		if ($fatals !== null) {
			if ($fatals['count'] > 0) {
				$add('COM_FGSYSTEMREPORT_SEC_FATALS', 'warning', (string) $fatals['count'],
					Text::sprintf('COM_FGSYSTEMREPORT_SEC_FATALS_FOUND', $fatals['count'], $fatals['top'] !== '' ? $fatals['top'] : '?'));
			} else {
				$add('COM_FGSYSTEMREPORT_SEC_FATALS', 'ok', '0', '');
			}
		}

		return $checks;
	}


	/**
	 * Live-check the latest available Joomla version from the official
	 * download servers (not from the local #__updates cache).
	 *
	 * Uses the JSON API for Joomla 5.4.1+ (downloads.joomla.org) and falls
	 * back to the legacy update XML feed for older versions, same servers
	 * Joomla itself uses to check for core updates.
	 *
	 * @return  string|null  Latest version string, or null if the check failed
	 */
	/**
	 * Fetch several URLs of this site in parallel for the exposure probes.
	 * Each body is capped (CURLOPT_WRITEFUNCTION aborts the transfer once the
	 * cap is reached), so a server that ignores the Range header and serves
	 * a huge file (e.g. a large error_log) never has it downloaded in full.
	 * TLS certificates are verified only when "probe_verify_tls" is on in the
	 * component options: the probes target this very site, and by default a
	 * self-signed or staging certificate must not hide an exposed file.
	 *
	 * @param   array  $urls   key => absolute URL
	 * @param   bool   $range  send "Range: bytes=0-256"
	 *
	 * @return  array  key => object (httpCode, body, headers)
	 */
	private static function probeUrls(array $urls, bool $range): array
	{
		$cap    = 16384;
		$verify = false;

		try {
			$verify = (int) \Joomla\CMS\Component\ComponentHelper::getParams('com_fgsystemreport')->get('probe_verify_tls', 0) === 1;
		} catch (\Throwable $e) {
			// default: do not verify
		}

		$multi   = curl_multi_init();
		$handles = [];
		$bodies  = [];
		$heads   = [];

		foreach ($urls as $key => $url) {
			$bodies[$key] = '';
			$heads[$key]  = [];
			$ch           = curl_init($url);
			$opts         = [
				CURLOPT_HTTPGET        => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 4,
				CURLOPT_CONNECTTIMEOUT => 3,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_SSL_VERIFYPEER => $verify,
				CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
				CURLOPT_USERAGENT      => self::selfUserAgent(),
				CURLOPT_HEADERFUNCTION => static function ($handle, $line) use (&$heads, $key) {
					if (strpos($line, ':') !== false) {
						[$n, $v] = explode(':', $line, 2);
						$heads[$key][strtolower(trim($n))] = trim($v);
					}

					return strlen($line);
				},
				CURLOPT_WRITEFUNCTION  => static function ($handle, $chunk) use (&$bodies, $key, $cap) {
					$room = $cap - strlen($bodies[$key]);

					if ($room > 0) {
						$bodies[$key] .= substr($chunk, 0, $room);
					}

					// Returning less than strlen($chunk) aborts the transfer
					return strlen($bodies[$key]) >= $cap ? 0 : strlen($chunk);
				},
			];

			if ($range) {
				$opts[CURLOPT_HTTPHEADER] = ['Range: bytes=0-256'];
			}

			curl_setopt_array($ch, $opts);
			curl_multi_add_handle($multi, $ch);
			$handles[$key] = $ch;
		}

		$running = null;
		do {
			curl_multi_exec($multi, $running);
			curl_multi_select($multi);
		} while ($running > 0);

		$responses = [];

		foreach ($handles as $key => $ch) {
			$responses[$key] = (object) [
				'httpCode' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
				'body'     => $bodies[$key],
				'headers'  => $heads[$key],
			];
			curl_multi_remove_handle($multi, $ch);
			curl_close($ch);
		}

		curl_multi_close($multi);

		return $responses;
	}

	/** A body that looks like a php.ini / .user.ini (a PHP directive on its own line). */
	private const PHP_INI_SIGNATURE = '/^\s*(\[PHP\]|(memory_limit|upload_max_filesize|post_max_size|display_errors|max_execution_time|max_input_vars|date\.timezone|auto_prepend_file|auto_append_file|open_basedir|error_log|session\.[a-z_]+)\s*=)/mi';

	/**
	 * Check a short list of commonly-forgotten sensitive paths (.env,
	 * .git internals, backup/config leftovers, phpinfo scripts...) for
	 * public HTTP exposure on the site's front end. Requests run in
	 * parallel via curl_multi with a short timeout, so the whole check
	 * costs roughly one request's worth of time, not N sequential ones.
	 *
	 * Two safeguards against false positives on hosts with "soft 404"
	 * behaviour (SEF router / custom 404 page / some security plugins or
	 * CDNs return HTTP 200 for literally any URL, including ones that
	 * don't exist):
	 *   1. A canary request to a random, guaranteed-nonexistent path is
	 *      sent alongside the real ones. If it also comes back 200, the
	 *      whole check is unreliable on this host and is reported as
	 *      indeterminate rather than flagging every path as exposed.
	 *   2. Real paths use GET with a `Range: bytes=0-256` header (HEAD is
	 *      blocked or mishandled - e.g. returns 200 with no body - on
	 *      some servers for dotfiles) and the returned content is checked
	 *      against a signature expected for that specific file, so a
	 *      generic 200 response (e.g. a custom error/maintenance page)
	 *      isn't mistaken for the real file.
	 *
	 * @return  object  ->available (bool, whether the check could run at
	 *                  all), ->reliable (bool, whether the canary probe
	 *                  confirms normal 404 behaviour), ->exposed (array
	 *                  of confirmed-exposed URLs, only meaningful when
	 *                  both of the above are true), ->blocked (path =>
	 *                  firewall name, probes a firewall refused: those
	 *                  paths could not be judged), ->soft404 (bool, a
	 *                  nonexistent address answers 200), ->leak (bool, an
	 *                  error page shows paths or a stack trace).
	 */
	public static function checkExposedSensitiveFiles(): object
	{
		$result = (object) [
			'available' => false,
			'reliable'  => false,
			'exposed'   => [],
			'blocked'   => [],
			'soft404'   => false,
			'leak'      => false,
		];

		if (!function_exists('curl_multi_init')) {
			return $result;
		}

		$root = rtrim(Uri::root(), '/');

		if ($root === '' || !preg_match('#^https?://#i', $root)) {
			return $result;
		}

		// path => regex the response body must match to be considered a
		// genuine hit, not just any 200 response
		$paths = [
			'.env'                   => '/^\s*[A-Za-z_][A-Za-z0-9_]*\s*=/m',
			'.git/config'             => '/\[core\]/',
			'.git/HEAD'               => '/^ref:|^[0-9a-f]{40}/',
			'configuration.php.bak'   => '/<\?php|class\s+Configuration/i',
			'configuration.php~'      => '/<\?php|class\s+Configuration/i',
			'configuration.php.old'   => '/<\?php|class\s+Configuration/i',
			'configuration.php.save'  => '/<\?php|class\s+Configuration/i',
			'phpinfo.php'             => '/phpinfo\(\)|PHP Version|<title>phpinfo/i',
			'error_log'               => '/PHP (Warning|Notice|Fatal error|Deprecated|Parse error)/i',
			// PHP configuration files left in the web root (leak limits, paths, settings)
			'.user.ini'               => self::PHP_INI_SIGNATURE,
			'php.ini'                 => self::PHP_INI_SIGNATURE,
		];

		$canaryPath = 'jc-probe-' . bin2hex(random_bytes(8));

		$targets = array_merge([$canaryPath => null], $paths);

		$urls = [];

		foreach ($targets as $path => $signature) {
			$urls[$path] = $root . '/' . $path;
		}

		$responses = self::probeUrls($urls, true);

		$result->available = true;

		$canaryResponse = $responses[$canaryPath];

		// A well-behaved server answers 404 to a random, nonexistent path. When it
		// answers success instead (a "soft 404"), a 200 alone proves nothing, so a
		// file counts only by its content (HardeningHelper::exposedByContent()).
		$result->soft404  = in_array($canaryResponse->httpCode, [200, 206], true);
		$result->reliable = true;

		$answers = [];

		foreach ($paths as $path => $signature) {
			$response = $responses[$path];

			$answers[$path] = ['code' => (int) $response->httpCode, 'body' => (string) $response->body];

			if (!in_array($response->httpCode, [200, 206], true)) {
				// A firewall refused the probe: the file itself was never looked at
				$fw = HardeningHelper::blockedByFirewall((int) $response->httpCode, $response->headers);

				if ($fw !== '') {
					$result->blocked[$path] = $fw;
				}
			}
		}

		$exposedPaths = HardeningHelper::exposedByContent($answers, $paths, (string) $canaryResponse->body);

		foreach ($exposedPaths as $path) {
			$result->exposed[] = $root . '/' . $path;
		}

		// Error pages that show paths or a stack trace: the page of a nonexistent address
		// and of the probes (a file that really is exposed is reported above, not here)
		$jroot = defined('JPATH_ROOT') ? JPATH_ROOT : '';

		foreach ($responses as $key => $response) {
			if (in_array($key, $exposedPaths, true)) {
				continue;
			}

			if (HardeningHelper::errorPageLeak((string) $response->body, $jroot)) {
				$result->leak = true;
				break;
			}
		}

		return $result;
	}

	/**
	 * Check whether any of the given site-root-relative directories return
	 * a browsable directory listing over HTTP (e.g. Apache's "Index of /"
	 * with no index.html/.htaccess protecting it). Uses the same canary
	 * approach as checkExposedSensitiveFiles() to avoid false positives on
	 * "soft 404" hosts.
	 *
	 * @param   array  $dirs  Site-root-relative directory names, e.g. ['tmp', 'logs']
	 *
	 * @return  array  Names of directories with an exposed listing
	 */
	public static function checkExposedDirectoryListing(array $dirs): array
	{
		if (!function_exists('curl_multi_init')) {
			return [];
		}

		$root = rtrim(Uri::root(), '/');

		if ($root === '' || !preg_match('#^https?://#i', $root)) {
			return [];
		}

		$canaryPath = 'jc-probe-dir-' . bin2hex(random_bytes(8)) . '/';
		$targets    = array_merge([$canaryPath], array_map(static function ($d) {
			return rtrim($d, '/') . '/';
		}, $dirs));

		$urls = [];

		foreach ($targets as $path) {
			$urls[$path] = $root . '/' . $path;
		}

		$responses = self::probeUrls($urls, false);

		$signature = '/<title>Index of |Parent Directory<\/a>|\[To Parent Directory\]/i';

		// Canary: a random nonexistent directory should NOT look like a
		// listing. If it does, this host's behaviour makes the check
		// unreliable, so skip it rather than risk a false positive.
		if (preg_match($signature, $responses[$canaryPath]->body ?? '')) {
			return [];
		}

		$exposed = [];

		foreach ($dirs as $dir) {
			$path = rtrim($dir, '/') . '/';
			$response = $responses[$path] ?? null;

			if ($response && in_array($response->httpCode, [200, 403], true)
				&& preg_match($signature, $response->body ?? '')) {
				$exposed[] = $dir;
			}
		}

		return $exposed;
	}

	/**
	 * Check the SSL certificate on the site's own domain (port 443) and
	 * return how many days remain until it expires.
	 *
	 * @return  object|null  Object with ->daysLeft (int), ->validTo (string
	 *                       Y-m-d), ->issuer (string); or null if the check
	 *                       could not connect (no HTTPS listener, DNS
	 *                       failure, etc.) or the host couldn't be
	 *                       determined.
	 */
	public static function checkSslCertificate(): ?object
	{
		$host = parse_url(Uri::root(), PHP_URL_HOST);

		if (empty($host)) {
			return null;
		}

		$context = stream_context_create([
			'ssl' => [
				'capture_peer_cert' => true,
				'verify_peer'       => false,
				'verify_peer_name'  => false,
			],
		]);

		$client = @stream_socket_client(
			'ssl://' . $host . ':443',
			$errno,
			$errstr,
			5,
			STREAM_CLIENT_CONNECT,
			$context
		);

		if (!$client) {
			return null;
		}

		$params = stream_context_get_params($client);
		fclose($client);

		if (empty($params['options']['ssl']['peer_certificate'])) {
			return null;
		}

		$cert = openssl_x509_parse($params['options']['ssl']['peer_certificate']);

		if (empty($cert['validTo_time_t'])) {
			return null;
		}

		$result           = new \stdClass();
		$result->daysLeft = (int) floor(($cert['validTo_time_t'] - time()) / 86400);
		$result->validTo  = date('Y-m-d', $cert['validTo_time_t']);
		$result->issuer   = $cert['issuer']['CN'] ?? $cert['issuer']['O'] ?? '';

		return $result;
	}

	/**
	 * The Vulnerable Extensions List as a plain list, cached for 6 hours. When
	 * the feed cannot be fetched the last good copy (kept for 30 days) is used
	 * and reported as stale, so a network problem never reads as "nothing
	 * vulnerable".
	 *
	 * @return  array{ok:bool,stale:bool,fetched:int,items:array<int,array{id:int,title:string,live:bool,created:string}>}
	 *
	 * @since   1.14.0
	 */
	public static function velItems(): array
	{
		$ttl   = 6 * 3600;
		$cache = null;
		$copy  = false;

		try {
			$cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
				->createCacheController('output', ['defaultgroup' => 'com_fgsystemreport_vel', 'lifetime' => 43200, 'caching' => true]);
			// kept as a JSON string: no dependence on how the cache handler serialises arrays
			$copy  = $cache->get('vel-items');
			$copy  = is_string($copy) ? json_decode($copy, true) : false;
		} catch (\Throwable $e) {
			$cache = null;
		}

		if (is_array($copy) && isset($copy['fetched'], $copy['items']) && time() - (int) $copy['fetched'] < $ttl) {
			return ['ok' => true, 'stale' => false, 'fetched' => (int) $copy['fetched'], 'items' => (array) $copy['items']];
		}

		$items = [];
		$data  = self::fetchVelFeed();

		foreach ((array) ($data['data']['items'] ?? []) as $row) {
			if (!is_array($row) || !isset($row['id'], $row['title'])) {
				continue;
			}

			$items[] = [
				'id'      => (int) $row['id'],
				'title'   => (string) $row['title'],
				'live'    => (string) ($row['status'] ?? '') === '1',
				'created' => substr((string) ($row['created'] ?? ''), 0, 10),
			];
		}

		if ($items) {
			$now = time();

			try {
				if ($cache) {
					$cache->store(json_encode(['fetched' => $now, 'items' => $items]), 'vel-items');
				}
			} catch (\Throwable $e) {
				// not cached: fetched again next time
			}

			return ['ok' => true, 'stale' => false, 'fetched' => $now, 'items' => $items];
		}

		if (is_array($copy) && !empty($copy['items'])) {
			return ['ok' => true, 'stale' => true, 'fetched' => (int) ($copy['fetched'] ?? 0), 'items' => (array) $copy['items']];
		}

		return ['ok' => false, 'stale' => false, 'fetched' => 0, 'items' => []];
	}

	/**
	 * curl options for the proxy set in Joomla's Global Configuration (empty
	 * when none is enabled). Intranet servers often reach the internet only
	 * through it.
	 *
	 * @return  array<int,mixed>
	 */
	public static function proxyCurlOptions(): array
	{
		try {
			$app = Factory::getApplication();

			if ((int) $app->get('proxy_enable', 0) === 1 && (string) $app->get('proxy_host', '') !== '') {
				$opts = [CURLOPT_PROXY => $app->get('proxy_host') . ':' . (int) $app->get('proxy_port', 8080)];

				if ((string) $app->get('proxy_user', '') !== '') {
					$opts[CURLOPT_PROXYUSERPWD] = $app->get('proxy_user') . ':' . $app->get('proxy_pass', '');
				}

				return $opts;
			}
		} catch (\Throwable $e) {
			// no proxy settings available: connect directly
		}

		return [];
	}

	/**
	 * Download the Joomla Vulnerable Extensions List feed with explicit limits:
	 * connect timeout 3 s, total timeout 8 s, response capped at 4 MB, TLS
	 * verified, HTTP 200 required. Without a timeout, file_get_contents()
	 * waits up to PHP's default_socket_timeout (60 s) and would stall the
	 * whole Security Check.
	 *
	 * @return  array|null  decoded feed ('success' true), or null when it could not be fetched or is invalid
	 */
	private static function fetchVelFeed(): ?array
	{
		$url = 'https://extensions.joomla.org/index.php?option=com_vel&format=json';
		$cap = 4 * 1048576;

		if (!function_exists('curl_init')) {
			return null;
		}

		$body   = '';
		$tooBig = false;
		$ch     = curl_init($url);

		curl_setopt_array($ch, self::proxyCurlOptions() + [
			CURLOPT_HTTPGET        => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT        => 8,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 2,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_USERAGENT      => 'FG-System-Report-VEL-Check',
			CURLOPT_WRITEFUNCTION  => static function ($handle, $chunk) use (&$body, &$tooBig, $cap) {
				if (strlen($body) + strlen($chunk) > $cap) {
					$tooBig = true;

					return 0; // abort the transfer
				}

				$body .= $chunk;

				return strlen($chunk);
			},
		]);

		$ok   = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($ok === false || $tooBig || $code !== 200 || $body === '') {
			return null;
		}

		$data = json_decode($body, true);

		return is_array($data) && !empty($data['success']) ? $data : null;
	}

	/**
	 * Validate the TLS certificate of the site's own domain the way a browser
	 * would: trusted chain and matching host name (PHP's CA bundle).
	 *
	 * @return  string|null  '' = valid; a short reason when validation fails;
	 *                       null when the host could not be reached at all
	 */
	public static function checkSslTrust(): ?string
	{
		$host = parse_url(Uri::root(), PHP_URL_HOST);

		if (empty($host)) {
			return null;
		}

		$context = stream_context_create([
			'ssl' => [
				'verify_peer'      => true,
				'verify_peer_name' => true,
				'peer_name'        => $host,
			],
		]);

		// PHP reports the OpenSSL reason only as warnings: collect them
		$warnings = [];
		set_error_handler(static function ($no, $msg) use (&$warnings) {
			$warnings[] = (string) $msg;

			return true;
		});

		try {
			$client = stream_socket_client('ssl://' . $host . ':443', $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);
		} finally {
			restore_error_handler();
		}

		if ($client) {
			fclose($client);

			return '';
		}

		// A socket-level error (refused, DNS, timeout) has an errno: not a
		// trust problem. A failed TLS handshake has errno 0.
		if ((int) $errno !== 0) {
			return null;
		}

		$reason = '';

		foreach ($warnings as $w) {
			if (preg_match('/OpenSSL Error messages:\s*(.+)$/s', $w, $m) || preg_match('/(certificate verify failed|did not match|self[- ]signed)[^\n]*/i', $w, $m)) {
				$reason = trim((string) preg_replace('/\s+/', ' ', $m[1] ?? $m[0]));
				break;
			}
		}

		return $reason !== '' ? mb_substr($reason, 0, 200) : 'certificate verification failed';
	}

	/**
	 * Look up the most recent successful backup made by Akeeba Backup
	 * (by far the most common Joomla backup extension), if it's installed.
	 *
	 * @return  object|null  Object with ->installed (bool) and
	 *                       ->lastBackupTimestamp (int|null, null means
	 *                       Akeeba is installed but no successful backup
	 *                       was ever recorded); or null if Akeeba Backup
	 *                       isn't installed at all.
	 */
	public static function checkBackupStatus(): ?object
	{
		$db = Factory::getContainer()->get('DatabaseDriver');

		// Akeeba Backup 9+ (current, Joomla 4/5/6-compatible) was renamed
		// from com_akeeba to com_akeebabackup, and its history table from
		// #__ak_stats to #__akeebabackup_backups - the column layout
		// (backupend, status) carried over though. Detect either
		// generation and query whichever one is actually present.
		$candidates = [
			'com_akeebabackup' => '#__akeebabackup_backups',
			'com_akeeba'       => '#__ak_stats',
		];

		$element = null;
		$table   = null;

		foreach ($candidates as $candidateElement => $candidateTable) {
			// Don't require enabled = 1: a component can be registered but
			// show enabled = 0 in some discover-install / manual-reinstall
			// edge cases while still working fine and having a readable
			// backup history - we only need it installed, not "active".
			$installedInDb = (int) $db->setQuery(
				"SELECT COUNT(*) FROM #__extensions WHERE type = 'component' AND element = " . $db->quote($candidateElement)
			)->loadResult();

			// Fall back to a filesystem check in case the extensions table
			// is out of sync with what's actually on disk.
			$installedOnDisk = is_dir(JPATH_ADMINISTRATOR . '/components/' . $candidateElement);

			if ($installedInDb || $installedOnDisk) {
				$element = $candidateElement;
				$table   = $candidateTable;
				break;
			}
		}

		if ($element === null) {
			return null;
		}

		$result            = new \stdClass();
		$result->installed = true;

		try {
			// Primary: explicitly successful backups (case-insensitive, in
			// case of schema variants across Akeeba versions).
			$lastBackupEnd = $db->setQuery(
				"SELECT MAX(backupend) FROM " . $table . " WHERE LOWER(status) = " . $db->quote('complete')
			)->loadResult();

			// Fallback: if nothing matched (e.g. a different status label
			// than expected), still show the most recent finished backup
			// run of any status rather than reporting "never".
			if (empty($lastBackupEnd)) {
				$lastBackupEnd = $db->setQuery(
					"SELECT MAX(backupend) FROM " . $table
				)->loadResult();
			}
		} catch (\Throwable $e) {
			// Table missing or schema differs from what we expect - report as "unknown", not a crash
			$lastBackupEnd = null;
		}

		// backupend may be stored as a Unix timestamp (legacy #__ak_stats)
		// or as a DATETIME string (seen on current #__akeebabackup_backups
		// installs) - handle both, and treat MySQL zero-dates as "none".
		$result->lastBackupTimestamp = null;

		if (!empty($lastBackupEnd)) {
			if (is_numeric($lastBackupEnd)) {
				$timestamp = (int) $lastBackupEnd;
			} else {
				$parsed    = strtotime((string) $lastBackupEnd);
				$timestamp = $parsed !== false ? $parsed : 0;
			}

			if ($timestamp > 0) {
				$result->lastBackupTimestamp = $timestamp;
			}
		}

		return $result;
	}

	/**
	 * Get this component's own installed version number, the same way
	 * getInstalledExtensions() derives it for every other extension (from
	 * #__extensions.manifest_cache) - so it always matches what the
	 * Installed Extensions page shows, without needing to touch this file
	 * every time the version is bumped.
	 *
	 * @return  string  e.g. "1.0.73", or "" if it couldn't be determined
	 */
	public static function getOwnVersion(): string
	{
		$db = Factory::getContainer()->get('DatabaseDriver');

		$manifestCache = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName('manifest_cache'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
				->where($db->quoteName('element') . ' = ' . $db->quote('com_fgsystemreport'))
		)->loadResult();

		if (empty($manifestCache)) {
			return '';
		}

		$decoded = json_decode($manifestCache, true);

		return $decoded['version'] ?? '';
	}

	/**
	 * Latest Joomla release according to the official servers. The result
	 * (including "unreachable") is cached for 60 minutes, so a server without
	 * internet access does not wait for a timeout on every page view.
	 */
	public static function fetchLatestJoomlaVersion(): ?string
	{
		try {
			$result = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
				->createCacheController('callback', ['defaultgroup' => 'com_fgsystemreport_joomlaver', 'lifetime' => 60])
				->get([self::class, 'fetchLatestJoomlaVersionRemote'], [], 'latest-joomla');

			return is_string($result) && $result !== '' ? $result : null;
		} catch (\Throwable $e) {
			return self::fetchLatestJoomlaVersionRemote();
		}
	}

	/**
	 * GET a URL with curl. Uses the proxy from Joomla's Global Configuration
	 * when one is enabled (intranet servers often reach the internet only
	 * through it). Returns null on any failure.
	 */
	private static function httpGetBody(string $url): ?string
	{
		if (!function_exists('curl_init')) {
			return null;
		}

		$ch = curl_init($url);

		$opts = [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 5,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_USERAGENT      => 'FG-System-Report-Version-Check',
			CURLOPT_SSL_VERIFYPEER => true,
		];

		$opts += self::proxyCurlOptions();

		curl_setopt_array($ch, $opts);
		$response = curl_exec($ch);
		$code     = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		return $response !== false && $code >= 200 && $code < 300 ? (string) $response : null;
	}

	/** Uncached lookup behind fetchLatestJoomlaVersion() (public: the cache controller calls it). */
	public static function fetchLatestJoomlaVersionRemote(): ?string
	{
		if (version_compare(JVERSION, '5.4.1', '>=')) {
			$body = self::httpGetBody('https://downloads.joomla.org/api/v1/latest/cms');
			$data = $body === null ? null : json_decode($body, true);

			if (empty($data['branches']) || !is_array($data['branches'])) {
				return null;
			}

			$latest = end($data['branches']);

			return !empty($latest['version']) ? (string) $latest['version'] : null;
		}

		$xmlContent = self::httpGetBody('https://update.joomla.org/core/list.xml');

		if ($xmlContent === null) {
			return null;
		}

		$xml = @simplexml_load_string($xmlContent);

		if (!$xml || !isset($xml->extension)) {
			return null;
		}

		$latestVersion = '';

		foreach ($xml->extension as $extension) {
			if ((string) $extension['name'] !== 'Joomla') {
				continue;
			}

			$version = (string) $extension['version'];

			if ($version && version_compare($version, $latestVersion, '>')) {
				$latestVersion = $version;
			}
		}

		return $latestVersion !== '' ? $latestVersion : null;
	}

	/**
	 * Turn an untranslated raw name/element (e.g. "plg_content_sigplus" or
	 * "COM_SOME_EXTENSION_XML_DESCRIPTION") into a readable label when no
	 * language file was available to translate it properly.
	 *
	 * @param   string  $raw  Raw name or element
	 *
	 * @return  string
	 */
	private static function prettifyExtensionName(string $raw): string
	{
		$name = $raw;

		// Strip a single known extension-type prefix (com_/mod_/plg_/tpl_/pkg_/lib_)
		if (preg_match('/^(com|mod|plg|tpl|pkg|lib)_(.+)$/i', $name, $m)) {
			$name = $m[2];
		}

		// Replace underscores/dashes with spaces and collapse repeats
		$name = trim(preg_replace('/[_\-]+/', ' ', $name));

		// Title-case each word
		$name = ucwords(strtolower($name));

		return $name !== '' ? $name : $raw;
	}

	public static function getInstalledExtensions(bool $includeCore = false, bool $hideOfficial = false): array
	{
		$db = Factory::getContainer()->get('DatabaseDriver');

		$query = $db->getQuery(true)
			->select('*')
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('name') . " IS NOT NULL AND " . $db->quoteName('name') . " != ''");

		if (!$includeCore) {
			$query->where($db->quoteName('locked') . ' = 0');
		}

		$query->order($db->quoteName('name') . ' ASC');
		$db->setQuery($query);
		$extensions = $db->loadObjectList() ?: [];

		// Available updates
		$updateRows = $db->setQuery('SELECT extension_id, version, description FROM #__updates')
			->loadObjectList('extension_id') ?: [];

		$lang = Factory::getApplication()->getLanguage();

		foreach ($extensions as $ext) {
			$manifest = json_decode($ext->manifest_cache, true);

			// Load the extension's .sys.ini so its name constant can be translated
			// (same approach as core com_installer Manage view)
			switch ($ext->type) {
				case 'component':
					$source = JPATH_ADMINISTRATOR . '/components/' . $ext->element;
					$lang->load($ext->element . '.sys', JPATH_ADMINISTRATOR)
						|| $lang->load($ext->element . '.sys', $source);
					break;

				case 'module':
					$base = $ext->client_id ? JPATH_ADMINISTRATOR : JPATH_SITE;
					$source = $base . '/modules/' . $ext->element;
					$lang->load($ext->element . '.sys', $base)
						|| $lang->load($ext->element . '.sys', $source);
					break;

				case 'plugin':
					$extName = 'plg_' . $ext->folder . '_' . $ext->element;
					$source = JPATH_PLUGINS . '/' . $ext->folder . '/' . $ext->element;
					$lang->load($extName . '.sys', JPATH_ADMINISTRATOR)
						|| $lang->load($extName . '.sys', $source);
					break;

				case 'template':
					$base = $ext->client_id ? JPATH_ADMINISTRATOR : JPATH_SITE;
					$source = $base . '/templates/' . $ext->element;
					$lang->load('tpl_' . $ext->element . '.sys', $base)
						|| $lang->load('tpl_' . $ext->element . '.sys', $source);
					break;

				case 'file':
					$lang->load('files_' . $ext->element . '.sys', JPATH_SITE);
					break;

				case 'library':
				case 'package':
				default:
					$lang->load($ext->element . '.sys', JPATH_SITE)
						|| $lang->load($ext->name . '.sys', JPATH_SITE);
					break;
			}

			$rawName = !empty($manifest['name']) ? $manifest['name'] : $ext->name;
			$translated = Text::_($rawName);
			if ($translated === $rawName && $ext->name !== $rawName) {
				$translated = Text::_($ext->name);
			}

			// If the language constant never resolved (no sys.ini for this extension),
			// fall back to a human-readable version of the raw name/element instead of
			// showing e.g. "plg_content_sigplus" verbatim.
			if (($translated === $rawName && preg_match('/^[A-Z0-9_]+$/', $translated))
				|| preg_match('/^(com|mod|plg|tpl|pkg|lib)_/i', $translated)) {
				$translated = self::prettifyExtensionName($translated);
			}

			$ext->display_name       = $translated;
			$ext->installed_version  = $manifest['version'] ?? '-';
			$ext->available_version  = $updateRows[$ext->extension_id]->version ?? '-';
			$ext->update_description = $updateRows[$ext->extension_id]->description ?? '-';
			$ext->author              = $manifest['author'] ?? '';
			$ext->is_official         = (trim((string) $ext->author) === 'Joomla! Project');
		}

		if ($hideOfficial) {
			$extensions = array_values(array_filter($extensions, static function ($ext) {
				return !$ext->is_official;
			}));
		}

		// Map of package names, keyed by extension_id
		$packageNames = [];
		foreach ($extensions as $ext) {
			if ($ext->type === 'package') {
				$packageNames[$ext->extension_id] = $ext->display_name;
			}
		}

		// Alphabetical by the name shown (the SQL order is by the raw name, a language constant
		// such as COM_FOO, so it differs), package members directly under their package
		$ordered = ExtensionOrderHelper::order($extensions, $packageNames);

		// Precompute display flags
		foreach ($ordered as $ext) {
			$ext->is_package     = ($ext->type === 'package');
			$ext->is_child       = (!$ext->is_package && !empty($ext->package_id) && isset($packageNames[$ext->package_id]));
			$ext->parent_package = $ext->is_child ? $packageNames[$ext->package_id] : null;
			$ext->has_update     = (!empty($ext->available_version) && $ext->available_version !== '-');
		}

		return $ordered;
	}

	/**
	 * Quick filters for the Installed Extensions list.
	 *
	 * @param   array   $list  Result of getInstalledExtensions()
	 * @param   string  $mode  all | updates | third | disabled
	 *                         (updates = update available, third = not
	 *                         authored by "Joomla! Project", disabled =
	 *                         not enabled)
	 *
	 * @return  array
	 */
	public static function applyExtensionQuickFilter(array $list, string $mode): array
	{
		switch ($mode) {
			case 'updates':
				$fn = static function ($e) { return $e->has_update; };
				break;
			case 'third':
				$fn = static function ($e) { return !$e->is_official; };
				break;
			case 'disabled':
				$fn = static function ($e) { return (int) $e->enabled !== 1; };
				break;
			default:
				return $list;
		}

		return array_values(array_filter($list, $fn));
	}

	/**
	 * Scan the currently active admin template's CSS (FontAwesome, the
	 * template's own template.css, and Joomla's bundled icomoon set) for
	 * icon classes (".icon-xxx") and return them grouped by source file -
	 * a quick reference for which icon classes actually exist to use in
	 * this admin template, without digging through CSS source by hand.
	 *
	 * @return  array  [file_path => string[] icon names (without the
	 *                 "icon-" prefix), sorted], only for files that were
	 *                 found and contained at least one match
	 */
	public static function getIconClasses(): array
	{
		$template = Factory::getApplication()->getTemplate();

		$candidateFiles = [
			JPATH_ROOT . '/administrator/templates/' . $template . '/css/vendor/fontawesome-free/fontawesome.css',
			JPATH_ROOT . '/media/templates/administrator/' . $template . '/css/vendor/fontawesome-free/fontawesome.css',
			JPATH_ROOT . '/administrator/templates/' . $template . '/css/template.css',
			JPATH_ROOT . '/media/templates/administrator/' . $template . '/css/template.css',
			JPATH_ROOT . '/media/jui/css/icomoon.css',
		];

		$result = [];

		foreach ($candidateFiles as $filePath) {
			if (!is_file($filePath) || !is_readable($filePath)) {
				continue;
			}

			$contents = @file_get_contents($filePath);

			if ($contents === false || $contents === '') {
				continue;
			}

			preg_match_all('/\.icon-([a-zA-Z0-9_-]+?)(?=[:,{\s])/', $contents, $matches);

			$icons = array_unique($matches[1] ?? []);
			$icons = array_values(array_filter($icons, static function ($name) {
				return $name !== 'link-hover';
			}));

			if (empty($icons)) {
				continue;
			}

			sort($icons);
			$result[$filePath] = $icons;
		}

		return $result;
	}

	/**
	 * Format a byte count with automatic unit selection (B/KB/MB/GB/TB/PB)
	 * instead of always showing raw bytes or a fixed unit.
	 *
	 * @param   int|float  $bytes  Size in bytes
	 *
	 * @return  string  e.g. "445,88 MB"
	 */
	public static function formatFileSize($bytes): string
	{
		static $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

		$i    = 0;
		$size = $bytes;

		while ($size >= 1024 && $i < count($units) - 1) {
			$size /= 1024;
			$i++;
		}

		$decimals = ($i === 0) ? 0 : 2;

		return number_format($size, $decimals, ',', ' ') . ' ' . $units[$i];
	}

	/**
	 * Walk $path and return the top $topN folders by size (descending) plus
	 * the overall total. Excluded folders are never entered at all, so
	 * 'total' is the sum of what was actually scanned - $path minus the
	 * excluded folders, not literally the whole disk.
	 *
	 * Single-pass traversal (folder structure and file sizes collected
	 * together), symlinked folders skipped entirely (would otherwise risk
	 * infinite recursion on a symlink loop), and permission errors during
	 * traversal caught so one unreadable folder doesn't abort the whole
	 * scan.
	 *
	 * Adapted from mod_jm_treesize (Maarten Blokdijk, jmodules.com), which
	 * Fero has maintained and improved through many iterations - the
	 * Joomla-3.x-compatible wrappers from that module aren't needed here
	 * since this component only targets Joomla 6.
	 *
	 * @param   string  $path     Root path to scan (e.g. JPATH_ROOT)
	 * @param   array   $exclude  Folder names to skip entirely, anywhere
	 *                            in the tree (e.g. ['cache', 'tmp', '.git'])
	 * @param   int     $topN     How many of the largest folders to return
	 *
	 * @return  array  ['dirs' => [path => bytes, ...] (already sorted,
	 *                 largest first), 'total' => int bytes]
	 */
	/**
	 * Cached wrapper around scanDiskUsage() - scanning JPATH_ROOT is
	 * comparatively expensive (a full filesystem traversal), so this is
	 * cached for 60 minutes via Joomla's own cache controller, the same
	 * pattern used for getSecurityChecks(). Uses its own cache group
	 * (separate from Security Check's) so force-refreshing disk usage
	 * never also discards the Security Check cache, and vice versa.
	 *
	 * @param   array  $exclude       Folder names to skip
	 * @param   int    $topN          How many of the largest folders to return
	 * @param   bool   $forceRefresh  Discard the cache and rescan now
	 *
	 * @return  array  ['dirs' => [...], 'total' => int, 'time' => int
	 *                 (unix timestamp of when the scan actually ran,
	 *                 whether serving fresh or from cache)]
	 */
	public static function getDiskUsageDisplayData(array $exclude, int $topN, bool $forceRefresh = false): array
	{
		$cacheId = 'disk-usage-' . md5(implode(',', $exclude) . '|' . $topN);

		try {
			$cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
				->createCacheController('callback', ['defaultgroup' => 'com_fgsystemreport_diskusage', 'lifetime' => 60]);

			if ($forceRefresh) {
				$cache->clean();
			}

			return $cache->get(
				[self::class, 'scanDiskUsageWithTimestamp'],
				[JPATH_ROOT, $exclude, $topN],
				$cacheId
			);
		} catch (\Throwable $e) {
			// Cache unavailable for any reason - compute directly rather
			// than breaking the page.
			return self::scanDiskUsageWithTimestamp(JPATH_ROOT, $exclude, $topN);
		}
	}

	/**
	 * scanDiskUsage() with a 'time' key added, so the cached payload
	 * carries its own creation timestamp - lets the page show "last
	 * scanned: X minutes ago" correctly whether serving fresh or cached
	 * data, without the cache controller itself needing to expose that.
	 *
	 * @param   string  $path     Root path to scan
	 * @param   array   $exclude  Folder names to skip
	 * @param   int     $topN     How many of the largest folders to return
	 *
	 * @return  array
	 */
	/** 'manual' or 'scheduler' - who triggered the current disk scan. */
	public static string $scanSource = 'manual';

	public static function scanDiskUsageWithTimestamp(string $path, array $exclude, int $topN): array
	{
		$scan         = self::scanDiskUsage($path, $exclude, $topN, self::getDiskScanLimits());
		$scan['time'] = time();

		// The folders left out of the scan (tmp, cache, logs) still count against a
		// hosting quota, and a verbose log or a full cache is what usually fills it:
		// measure them separately so the quota row can add them.
		$scan['excluded'] = 0;

		if (empty($scan['partial'])) {
			$app        = Factory::getApplication();
			$candidates = [
				(string) $app->get('tmp_path', JPATH_ROOT . '/tmp'),
				JPATH_ROOT . '/cache',
				JPATH_ADMINISTRATOR . '/cache',
				(string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'),
			];

			// Each folder gets at most 10 seconds on top of the scan itself.
			$limits         = self::getDiskScanLimits();
			$limits['time'] = $limits['time'] > 0 ? min(10, $limits['time']) : 10;

			foreach (DiskHistoryHelper::leftOutFolders($candidates, $exclude, $path) as $folder) {
				if (is_dir($folder)) {
					$scan['excluded'] += (int) self::scanDiskUsage($folder, [], 1, $limits)['total'];
				}
			}
		}

		// This only runs on a real scan (cache miss / forced rescan), so each
		// run is one snapshot for the Disk Usage comparison. A partial scan
		// (a limit was hit) is NOT stored: its numbers are not comparable
		// with a complete scan and would raise false growth/shrink alerts.
		if (empty($scan['partial'])) {
			DiskHistoryHelper::record($exclude, $scan);
			GrowthAlertHelper::check($exclude, self::$scanSource);
		}

		return $scan;
	}

	/**
	 * Resource limits for the disk scan, from the component options.
	 * 0 = unlimited.
	 *
	 * @return  array  ['max_items' => int, 'time' => int seconds]
	 */
	public static function getDiskScanLimits(): array
	{
		$params = \Joomla\CMS\Component\ComponentHelper::getParams('com_fgsystemreport');

		return [
			'max_items' => max(0, (int) $params->get('disk_scan_max_items', 500000)),
			'time'      => max(0, (int) $params->get('disk_scan_time_limit', 25)),
		];
	}

	/**
	 * PHP memory_limit in bytes (-1 / unparsable => 0 = no limit).
	 */
	private static function memoryLimitBytes(): int
	{
		$raw = trim((string) ini_get('memory_limit'));

		if ($raw === '' || $raw === '-1') {
			return 0;
		}

		// Accepts 512M, 512 M, 512MB, 1G, 1024K, plain bytes.
		if (!preg_match('/^\s*(\d+)\s*([kmg])?b?\s*$/i', $raw, $m)) {
			return 0;
		}

		$n    = (float) $m[1];
		$unit = strtolower($m[2] ?? '');

		if ($unit === 'g') {
			$n *= 1073741824;
		} elseif ($unit === 'm') {
			$n *= 1048576;
		} elseif ($unit === 'k') {
			$n *= 1024;
		}

		return (int) $n;
	}

	/**
	 * Walk the tree under $path and sum file sizes per folder.
	 *
	 * Bounded: the walk stops early (result flagged 'partial') when the
	 * number of visited entries, the elapsed time or the memory use (80 % of
	 * memory_limit) exceeds its limit, so a huge site cannot exhaust PHP's
	 * time/memory. The tree is walked depth-first, so a partial result
	 * covers a subset of the tree, not an even sample.
	 *
	 * @param   string  $path     Root path
	 * @param   array   $exclude  Folder names to skip
	 * @param   int     $topN     How many of the largest folders to return
	 * @param   array   $limits   ['max_items' => int, 'time' => int] (0 = unlimited)
	 *
	 * @return  array  ['dirs', 'total', 'scanned' => int, 'partial' => bool,
	 *                 'reason' => ''|'items'|'time'|'memory']
	 */
	public static function scanDiskUsage(string $path, array $exclude, int $topN, array $limits = []): array
	{
		$maxItems  = (int) ($limits['max_items'] ?? 0);
		$timeLimit = (int) ($limits['time'] ?? 0);
		$memLimit  = self::memoryLimitBytes();
		$started   = microtime(true);
		$visited   = 0;
		$reason    = '';
		$rootPath  = rtrim($path, '/\\');
		$dirlist   = [];
		$totalSize = 0;
		// folder => its immediate parent folder, built during the same
		// traversal. SplFileInfo::getPath() returns the parent path
		// without string-parsing (unlike dirname()), so walking up to the
		// root afterwards is array lookups against this map, not repeated
		// dirname() calls for every file in a deeply nested tree.
		$parentOf = [];

		try {
			$dirIterator = new \RecursiveDirectoryIterator(
				$path,
				\RecursiveDirectoryIterator::SKIP_DOTS | \FilesystemIterator::SKIP_DOTS
			);
			$filtered = new DiskScan\ExcludeFilter($dirIterator, array_flip($exclude));
			$objects  = new \RecursiveIteratorIterator(
				$filtered,
				\RecursiveIteratorIterator::SELF_FIRST,
				\RecursiveIteratorIterator::CATCH_GET_CHILD
			);
		} catch (\UnexpectedValueException $e) {
			// $path itself can't be opened (e.g. bad permissions) - nothing to scan.
			return ['dirs' => [], 'total' => 0, 'scanned' => 0, 'partial' => false, 'reason' => ''];
		}

		// Manual iteration instead of foreach: CATCH_GET_CHILD only catches
		// errors from automatic descent via getChildren(), not exceptions
		// thrown directly from valid()/current()/next() (e.g. an
		// open_basedir restriction on a specific subfolder) - those are
		// caught manually here so one unreadable folder gets skipped and
		// scanning continues instead of the whole thing failing.
		$objects->rewind();

		while (true) {
			try {
				if (!$objects->valid()) {
					break;
				}

				$object = $objects->current();
			} catch (\UnexpectedValueException $e) {
				try {
					$objects->next();
				} catch (\UnexpectedValueException $e2) {
					break;
				}

				continue;
			}

			$visited++;

			// Check the (cheap) item cap every entry, time/memory every 500.
			if ($maxItems > 0 && $visited > $maxItems) {
				$reason = 'items';
				break;
			}

			if ($visited % 500 === 0) {
				if ($timeLimit > 0 && (microtime(true) - $started) > $timeLimit) {
					$reason = 'time';
					break;
				}

				if ($memLimit > 0 && memory_get_usage(true) > $memLimit * 0.8) {
					$reason = 'memory';
					break;
				}
			}

			if ($object->isDir()) {
				$dirPath = $object->getPathName();
				$dirlist[$dirPath]  = 0;
				$parentOf[$dirPath] = $object->getPath();
			} else {
				// A dangling symlink (or a file that vanished mid-scan) makes
				// getSize() throw - count it as 0 instead of aborting the scan.
				try {
					$size = (int) $object->getSize();
				} catch (\RuntimeException $e) {
					$size = 0;
				}

				$totalSize += $size;
				$dir = $object->getPath();

				while (isset($dirlist[$dir]) || $dir === $rootPath) {
					if (isset($dirlist[$dir])) {
						$dirlist[$dir] += $size;
					}

					if ($dir === $rootPath) {
						break;
					}

					$dir = $parentOf[$dir] ?? $rootPath;
				}
			}

			try {
				$objects->next();
			} catch (\UnexpectedValueException $e) {
				break;
			}
		}

		return [
			'dirs'    => self::topNFolders($dirlist, $topN),
			'total'   => $totalSize,
			'scanned' => min($visited, $maxItems > 0 ? $maxItems : $visited),
			'partial' => $reason !== '',
			'reason'  => $reason,
		];
	}

	/**
	 * Pick the $n largest entries from $dirlist without sorting the whole
	 * array - a bounded min-heap of size $n: O(folders x log n) instead of
	 * O(folders x log folders) from a full sort when only a handful of
	 * rows are actually needed.
	 *
	 * @param   array  $dirlist  [path => bytes]
	 * @param   int    $n        How many to return
	 *
	 * @return  array  [path => bytes], sorted largest first
	 */
	private static function topNFolders(array $dirlist, int $n): array
	{
		if ($n <= 0 || !$dirlist) {
			return [];
		}

		$heap = new DiskScan\TopHeap();

		foreach ($dirlist as $path => $size) {
			if ($heap->count() < $n) {
				$heap->insert([$size, $path]);
			} elseif ($size > $heap->top()[0]) {
				$heap->extract();
				$heap->insert([$size, $path]);
			}
		}

		// The heap yields items smallest-to-largest - reverse for descending display order.
		$top = [];

		while (!$heap->isEmpty()) {
			[$size, $path] = $heap->extract();
			$top[$path] = $size;
		}

		return array_reverse($top, true);
	}
}
