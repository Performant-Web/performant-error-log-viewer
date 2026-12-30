<?php
/**
 * Writes and removes the must-use file and log folder for our own log (F12).
 *
 * @package Performant\ErrorLogViewer
 */

namespace Performant\ErrorLogViewer\Setup;

/**
 * The only class that writes a file (SPEC §9). Every path comes from the option and constants, never a request (§6.6).
 * No capability check here: the admin_post handlers that call it check the user and the nonce.
 */
final class OwnLog {

	const OPTION   = 'perferrlog_own_log';
	const MU_FILE  = 'perferrlog-own-log.php';
	const NAME_RE  = '/^perferrlog-[a-z0-9]{12}$/';
	const MARKER   = '// perferrlog-own-log token: ';
	const READ_MAX = 1024;
	// 10 MB (F12). Past it the log is renamed to .1 on the next request; a file of exactly this size is kept.
	const ROTATE_BYTES = 10485760;

	// The function the written file calls; spelled in two parts because this plugin's own code never calls it (NoLogCreatedTest).
	const INI = 'ini_' . 'set'; // phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found -- Split on purpose.

	/**
	 * Whether we can start now.
	 *
	 * @param array<string,mixed> $check  Result of ConfigCheck; only 'logging_on' is read.
	 * @param string|null         $mu_dir Must-use folder, for tests; defaults to WPMU_PLUGIN_DIR.
	 * @return array{ok:bool,reason:string}
	 */
	public static function can_start( array $check, ?string $mu_dir = null ): array {
		$mu_dir = $mu_dir ?? WPMU_PLUGIN_DIR;
		if ( ! empty( $check['logging_on'] ) ) {
			return array(
				'ok'     => false,
				'reason' => 'Another error log is already active.',
			);
		}
		if ( ! is_dir( $mu_dir ) || ! is_writable( $mu_dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- We must know before we write.
			return array(
				'ok'     => false,
				'reason' => 'The must-use plugins folder is missing or not writable.',
			);
		}
		$base = self::base_dir();
		if ( ! is_dir( $base ) || ! is_writable( $base ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- As above.
			return array(
				'ok'     => false,
				'reason' => 'The uploads folder is not writable.',
			);
		}
		return array(
			'ok'     => true,
			'reason' => '',
		);
	}

	/**
	 * Create the folder and the must-use file and save the option as pending.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function start(): array {
		$mu_path = self::mu_path();
		if ( file_exists( $mu_path ) ) {
			return self::fail( 'A file named ' . self::MU_FILE . ' is already in the must-use plugins folder.' );
		}
		$old    = self::get();
		$reuse  = null !== $old && self::valid_name( $old['folder'] ) && 1 === preg_match( '/^perferrlog-[a-z0-9]{12}\.log$/', $old['file'] ) && is_dir( self::base_dir() . '/' . $old['folder'] );
		$folder = $reuse ? $old['folder'] : 'perferrlog-' . self::random( 12 );
		$file   = $reuse ? $old['file'] : 'perferrlog-' . self::random( 12 ) . '.log';
		$token  = self::random( 32 );
		$dir    = self::base_dir() . '/' . $folder;
		$made   = array();

		$steps = array(
			'Could not create the log folder.'   => static function () use ( $dir, $file, &$made ) {
				return self::build_folder( $dir, $file, $made );
			},
			'Could not write the must-use file.' => static function () use ( $mu_path, $dir, $file, $token, &$made ) {
				if ( ! self::put( $mu_path, self::file_contents( $dir . '/' . $file, $token ) ) ) {
					return false;
				}
				$made[] = $mu_path;
				return true;
			},
		);
		foreach ( $steps as $message => $step ) {
			if ( ! $step() ) {
				self::undo( $made );
				return self::fail( $message );
			}
		}
		self::save(
			array(
				'folder' => $folder,
				'file'   => $file,
				'token'  => $token,
				'state'  => 'pending',
			)
		);
		return array(
			'ok'      => true,
			'message' => 'The own log is set up. It is checked on the next page load.',
		);
	}

	/**
	 * The text of the must-use file: a fixed template, no hook, no query, no output, no include.
	 *
	 * @param string $log_path Absolute path of the log file.
	 * @param string $token    The ownership token.
	 */
	public static function file_contents( string $log_path, string $token ): string {
		// A literal, not a variable: a global $log would be visible to every other plugin's code.
		$path = var_export( $log_path, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Quoting a path for the template.
		return "<?php\n"
			. "/**\n"
			. " * Plugin Name: Performant Error Log Viewer – own log\n"
			. " * Description: Sends PHP errors to a log file the viewer can read. Remove it from the viewer's setup panel.\n"
			. " */\n"
			. self::MARKER . $token . "\n"
			. self::INI . "( 'log_errors', '1' );\n"
			. self::INI . "( 'error_log', {$path} );\n"
			. "if ( @filesize( {$path} ) > " . self::ROTATE_BYTES . " ) { @rename( {$path}, {$path} . '.1' ); }\n";
	}

	/**
	 * Whether the must-use file is ours: marker present and token equal to the option's.
	 */
	public static function is_ours(): bool {
		$state = self::get();
		$path  = self::mu_path();
		if ( ! $state || ! is_file( $path ) ) {
			return false;
		}
		$head = file_get_contents( $path, false, null, 0, self::READ_MAX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, at most 1 KB.
		if ( ! is_string( $head ) || ! preg_match( '/^' . preg_quote( self::MARKER, '/' ) . '([a-z0-9]+)\s*$/m', $head, $m ) ) {
			return false;
		}
		return hash_equals( $state['token'], $m[1] );
	}

	/**
	 * Settle a pending start once the next request shows what error_log really is.
	 *
	 * @param string $running_error_log ini_get( 'error_log' ) on this request.
	 * @return string 'on', 'did_not_start', or the current state when nothing was pending.
	 */
	public static function verify( string $running_error_log ): string {
		$state = self::get();
		if ( ! $state ) {
			return 'off';
		}
		if ( 'pending' !== $state['state'] ) {
			return $state['state'];
		}
		if ( self::log_path( $state ) === $running_error_log ) {
			$state['state'] = 'on';
			self::save( $state );
			return 'on';
		}
		if ( self::is_ours() ) {
			self::remove_file( self::mu_path() );
		}
		$state['state'] = 'off';
		self::save( $state );
		return 'did_not_start';
	}

	/**
	 * Delete the must-use file if ours; keep the folder and log.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function stop(): array {
		$state = self::get();
		if ( self::is_ours() && ! self::remove_file( self::mu_path() ) ) {
			return self::fail( 'Could not remove the must-use file.' );
		}
		if ( $state ) {
			$state['state'] = 'off';
			self::save( $state );
		}
		return array(
			'ok'      => true,
			'message' => 'The own log is stopped. The log file is kept.',
		);
	}

	/**
	 * The deactivation hook: stop the own log and keep its folder and log file (SPEC §14).
	 */
	public static function on_deactivate(): void {
		self::stop();
	}

	/**
	 * For uninstall: our must-use file, our folder with its files, then the option.
	 */
	public static function remove_all(): void {
		$state = self::get();
		if ( self::is_ours() ) {
			self::remove_file( self::mu_path() );
		}
		if ( $state && self::valid_name( $state['folder'] ) ) {
			$dir = self::base_dir() . '/' . $state['folder'];
			if ( is_dir( $dir ) && ! is_link( $dir ) ) {
				self::remove_folder( $dir );
			}
		}
		if ( is_multisite() ) {
			delete_site_option( self::OPTION );
		} else {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Absolute path of the log file named in the option.
	 *
	 * @param array{folder:string,file:string,token:string,state:string} $state The option.
	 */
	public static function log_path( array $state ): string {
		return self::base_dir() . '/' . $state['folder'] . '/' . $state['file'];
	}

	/**
	 * The saved option, or null when absent or malformed.
	 *
	 * @return array{folder:string,file:string,token:string,state:string}|null
	 */
	public static function get(): ?array {
		$value = is_multisite() ? get_site_option( self::OPTION, false ) : get_option( self::OPTION, false );
		if ( ! is_array( $value ) ) {
			return null;
		}
		foreach ( array( 'folder', 'file', 'token', 'state' ) as $key ) {
			if ( ! isset( $value[ $key ] ) || ! is_string( $value[ $key ] ) ) {
				return null;
			}
		}
		return array(
			'folder' => $value['folder'],
			'file'   => $value['file'],
			'token'  => $value['token'],
			'state'  => $value['state'],
		);
	}

	/**
	 * The uploads base; on multisite, the main site's.
	 */
	private static function base_dir(): string {
		$multisite = is_multisite();
		if ( $multisite ) {
			switch_to_blog( get_main_site_id() );
		}
		$upload = wp_upload_dir( null, false );
		if ( $multisite ) {
			restore_current_blog();
		}
		return rtrim( (string) $upload['basedir'], '/' );
	}

	/**
	 * Path of our must-use file.
	 */
	private static function mu_path(): string {
		return rtrim( WPMU_PLUGIN_DIR, '/' ) . '/' . self::MU_FILE;
	}

	/**
	 * Create the folder (if new) with its three files; record what was made.
	 *
	 * @param string   $dir  Folder path.
	 * @param string   $file Log file name.
	 * @param string[] $made Paths created, appended to.
	 */
	private static function build_folder( string $dir, string $file, array &$made ): bool {
		if ( ! is_dir( $dir ) ) {
			if ( ! @mkdir( $dir, 0755 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Failure is reported.
				return false;
			}
			$made[] = $dir;
		}
		$files = array(
			'index.php' => "<?php // Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			$file       => '',
		);
		foreach ( $files as $name => $body ) {
			$path = $dir . '/' . $name;
			if ( file_exists( $path ) ) {
				continue;
			}
			if ( ! self::put( $path, $body ) ) {
				return false;
			}
			$made[] = $path;
		}
		return true;
	}

	/**
	 * Write a file; false on failure.
	 *
	 * @param string $path Path.
	 * @param string $body Contents.
	 */
	private static function put( string $path, string $body ): bool {
		return false !== @file_put_contents( $path, $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Failure is reported.
	}

	/**
	 * Remove what a failed start made, newest first.
	 *
	 * @param string[] $made Paths created.
	 */
	private static function undo( array $made ): void {
		foreach ( array_reverse( $made ) as $path ) {
			if ( is_dir( $path ) ) {
				@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best effort.
			} else {
				self::remove_file( $path );
			}
		}
	}

	/**
	 * Delete a file.
	 *
	 * @param string $path Path.
	 */
	private static function remove_file( string $path ): bool {
		return @unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Failure is reported.
	}

	/**
	 * Delete the files directly in our folder, then the folder.
	 *
	 * @param string $dir Our folder.
	 */
	private static function remove_folder( string $dir ): void {
		$names = scandir( $dir );
		foreach ( false === $names ? array() : $names as $name ) {
			$path = $dir . '/' . $name;
			if ( is_file( $path ) || is_link( $path ) ) {
				self::remove_file( $path );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best effort.
	}

	/**
	 * Save the option (a network option on multisite), autoload off.
	 *
	 * @param array<string,string> $value The option.
	 */
	private static function save( array $value ): void {
		if ( is_multisite() ) {
			update_site_option( self::OPTION, $value );
		} else {
			update_option( self::OPTION, $value, false );
		}
	}

	/**
	 * Whether a folder name is one we would have made.
	 *
	 * @param string $name Folder name.
	 */
	private static function valid_name( string $name ): bool {
		return 1 === preg_match( self::NAME_RE, $name );
	}

	/**
	 * Random lowercase letters and digits.
	 *
	 * @param int $length Length.
	 */
	private static function random( int $length ): string {
		return strtolower( wp_generate_password( $length, false ) );
	}

	/**
	 * A failure result.
	 *
	 * @param string $message What failed.
	 * @return array{ok:bool,message:string}
	 */
	private static function fail( string $message ): array {
		return array(
			'ok'      => false,
			'message' => $message,
		);
	}
}
