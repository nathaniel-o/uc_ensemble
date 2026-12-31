<?php
/**
 * Stepped export: database + wp-content into a .zip via short AJAX ticks.
 *
 * Avoids gateway 504s by never doing the whole site in one HTTP request.
<<<<<<< Updated upstream
 * Files are stored (not deflated) straight from their live paths. The zip is
 * appended one tick at a time — ZipArchive::close() rewrites the whole archive,
 * which turns a few-gigabyte export into hundreds of gigabytes of copying.
=======
 * Files are added into the zip from their live paths (no full wp-content duplicate).
>>>>>>> Stashed changes
 *
 * @package UC_Migrate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UC_Migrate_Export {

<<<<<<< Updated upstream
	const BATCH_ROWS      = 200;
	const STEP_SECONDS    = 20;
	const STEP_BYTES      = 268435456;
	const JOB_OPTION      = 'uc_migrate_export_job';
=======
	const BATCH_ROWS     = 200;
	const STEP_SECONDS   = 12;
	const JOB_OPTION     = 'uc_migrate_export_job';
>>>>>>> Stashed changes
	const TABLES_PER_TICK = 2;

	/** @var string[] */
	private $exclude_dir_names = array(
		'node_modules',
		'.git',
		'.svn',
		'.cache',
		'cache',
		'uc-migrate',
		'ai1wm-backups',
		'all-in-one-wp-migration',
	);

	public function hooks(): void {
		add_action( 'wp_ajax_uc_migrate_export_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_uc_migrate_export_step', array( $this, 'ajax_step' ) );
		add_action( 'wp_ajax_uc_migrate_export_status', array( $this, 'ajax_status' ) );
		add_action( 'wp_ajax_uc_migrate_export_cancel', array( $this, 'ajax_cancel' ) );
	}

	/**
	 * Blocking full run (CLI / small sites). Prefer ajax_* for browser.
	 *
	 * @param array{exclude_aio?:bool} $args Options.
	 * @return array{ok:bool,path?:string,url?:string,error?:string,manifest?:array}
	 */
	public function run( array $args = array() ): array {
		$start = $this->start_job( ! empty( $args['exclude_aio'] ) );
		if ( empty( $start['ok'] ) ) {
			return $start;
<<<<<<< Updated upstream
		}

		$guard = 0;
		while ( $guard < 100000 ) {
			++$guard;
			$result = $this->tick();
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => $result['error'] ?? 'Export failed.',
				);
			}
			if ( ! empty( $result['done'] ) ) {
				return array(
					'ok'       => true,
					'path'     => $result['path'] ?? '',
					'url'      => $result['url'] ?? '',
					'manifest' => $result['manifest'] ?? null,
				);
			}
		}

		return array(
			'ok'    => false,
			'error' => 'Export exceeded step guard limit.',
		);
	}

	public function ajax_start(): void {
		$this->authorize();
		$exclude_aio = ! empty( $_POST['exclude_aio'] );
		$result      = $this->start_job( $exclude_aio );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ?? 'Could not start export.' ), 500 );
		}
		wp_send_json_success( $result );
	}

	public function ajax_step(): void {
		$this->authorize();
		$result = $this->tick();
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => $result['error'] ?? 'Export step failed.',
					'job'     => $this->get_job(),
				),
				500
			);
		}
		wp_send_json_success( $result );
	}

	public function ajax_status(): void {
		$this->authorize();
		$job = $this->get_job();
		wp_send_json_success(
			array(
				'job' => $job,
			)
		);
	}

	public function ajax_cancel(): void {
		$this->authorize();
		$job = $this->get_job();
		if ( is_array( $job ) && ! empty( $job['work_dir'] ) ) {
			UC_Migrate_Storage::rrmdir( (string) $job['work_dir'] );
		}
		if ( is_array( $job ) && ! empty( $job['zip_path'] ) && is_file( (string) $job['zip_path'] ) ) {
			@unlink( (string) $job['zip_path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		delete_option( self::JOB_OPTION );
		wp_send_json_success( array( 'cancelled' => true ) );
	}

	/**
	 * @return array{ok:bool,error?:string,job?:array}
	 */
	private function start_job( bool $exclude_aio ): array {
=======
		}

		$guard = 0;
		while ( $guard < 100000 ) {
			++$guard;
			$result = $this->tick();
			if ( empty( $result['ok'] ) ) {
				return array(
					'ok'    => false,
					'error' => $result['error'] ?? 'Export failed.',
				);
			}
			if ( ! empty( $result['done'] ) ) {
				return array(
					'ok'       => true,
					'path'     => $result['path'] ?? '',
					'url'      => $result['url'] ?? '',
					'manifest' => $result['manifest'] ?? null,
				);
			}
		}

		return array(
			'ok'    => false,
			'error' => 'Export exceeded step guard limit.',
		);
	}

	public function ajax_start(): void {
		$this->authorize();
		$exclude_aio = ! empty( $_POST['exclude_aio'] );
		$result      = $this->start_job( $exclude_aio );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ?? 'Could not start export.' ), 500 );
		}
		wp_send_json_success( $result );
	}

	public function ajax_step(): void {
		$this->authorize();
		$result = $this->tick();
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => $result['error'] ?? 'Export step failed.',
					'job'     => $this->get_job(),
				),
				500
			);
		}
		wp_send_json_success( $result );
	}

	public function ajax_status(): void {
		$this->authorize();
		$job = $this->get_job();
		wp_send_json_success(
			array(
				'job' => $job,
			)
		);
	}

	public function ajax_cancel(): void {
		$this->authorize();
		$job = $this->get_job();
		if ( is_array( $job ) && ! empty( $job['work_dir'] ) ) {
			UC_Migrate_Storage::rrmdir( (string) $job['work_dir'] );
		}
		if ( is_array( $job ) && ! empty( $job['zip_path'] ) && is_file( (string) $job['zip_path'] ) ) {
			@unlink( (string) $job['zip_path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		delete_option( self::JOB_OPTION );
		wp_send_json_success( array( 'cancelled' => true ) );
	}

	/**
	 * @return array{ok:bool,error?:string,job?:array}
	 */
	private function start_job( bool $exclude_aio ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return array(
				'ok'    => false,
				'error' => 'PHP ZipArchive extension is required.',
			);
		}

>>>>>>> Stashed changes
		UC_Migrate_Storage::ensure_dirs();

		$old = $this->get_job();
		if ( is_array( $old ) && ! empty( $old['work_dir'] ) && is_dir( (string) $old['work_dir'] ) ) {
			UC_Migrate_Storage::rrmdir( (string) $old['work_dir'] );
		}

		$stamp    = gmdate( 'Ymd-His' );
		$work_dir = trailingslashit( UC_Migrate_Storage::staging_dir() ) . 'export-' . $stamp;
		wp_mkdir_p( $work_dir );

		$zip_name = 'uc-migrate-' . $stamp . '.zip';
<<<<<<< Updated upstream
		// Stay out of exports/ until finalize so a half-written archive is not offered for download.
		$zip_path = trailingslashit( $work_dir ) . $zip_name;

		$job = array(
=======
		$zip_path = trailingslashit( UC_Migrate_Storage::exports_dir() ) . $zip_name;

		$queue = $this->initial_queue();
		$job   = array(
>>>>>>> Stashed changes
			'id'            => $stamp,
			'phase'         => 'database_init',
			'exclude_aio'   => $exclude_aio,
			'work_dir'      => $work_dir,
			'zip_path'      => $zip_path,
			'zip_name'      => $zip_name,
			'sql_path'      => trailingslashit( $work_dir ) . 'database.sql',
			'tables'        => array(),
			'table_index'   => 0,
<<<<<<< Updated upstream
			'queue_cursor'  => 0,
			'queue_seeded'  => false,
			'queued'        => 0,
			'visited'       => 0,
=======
			'queue'         => $queue,
>>>>>>> Stashed changes
			'files_added'   => 0,
			'bytes_added'   => 0,
			'message'       => 'Starting export…',
			'percent'       => 1,
			'started_at'    => time(),
			'updated_at'    => time(),
			'error'         => null,
		);

		$this->save_job( $job );

		return array(
			'ok'  => true,
			'job' => $job,
		);
	}

	/**
	 * One short tick of export work.
	 *
	 * @return array{ok:bool,done?:bool,error?:string,message?:string,percent?:int,path?:string,url?:string,manifest?:array,job?:array}
	 */
	public function tick(): array {
<<<<<<< Updated upstream
		ignore_user_abort( true );
		@set_time_limit( self::STEP_SECONDS + 45 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
=======
		@set_time_limit( self::STEP_SECONDS + 30 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
>>>>>>> Stashed changes
		@ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$job = $this->get_job();
		if ( ! is_array( $job ) ) {
			return array(
				'ok'    => false,
				'error' => 'No export job in progress.',
			);
		}

<<<<<<< Updated upstream
		$phase    = (string) ( $job['phase'] ?? '' );
		$response = null;
		$lock     = false;

		try {
			$lock = $this->acquire_lock( $job );
			if ( null === $lock ) {
				$response = array(
					'ok'      => true,
					'done'    => false,
					'message' => (string) ( $job['message'] ?? 'Export in progress…' ),
					'percent' => (int) ( $job['percent'] ?? 0 ),
					'job'     => $job,
				);
			} else {
				switch ( $phase ) {
					case 'database_init':
						$job = $this->phase_database_init( $job );
						break;
					case 'database':
						$job = $this->phase_database( $job );
						break;
					case 'zip_sql':
						$job = $this->phase_zip_sql( $job );
						break;
					case 'files':
						$job = $this->phase_files( $job );
						break;
					case 'finalize':
						$job = $this->phase_finalize( $job );
						break;
					case 'done':
						$response = $this->done_payload( $job );
						break;
					case 'error':
						$response = array(
							'ok'    => false,
							'error' => (string) ( $job['error'] ?? 'Export failed.' ),
							'job'   => $job,
						);
						break;
					default:
						$response = array(
							'ok'    => false,
							'error' => 'Unknown export phase: ' . $phase,
						);
						break;
				}

				if ( null === $response ) {
					$this->save_job( $job );
					if ( 'done' === $job['phase'] ) {
						$response = $this->done_payload( $job );
					} elseif ( 'error' === $job['phase'] ) {
						$response = array(
							'ok'    => false,
							'error' => (string) ( $job['error'] ?? 'Export failed.' ),
							'job'   => $job,
						);
					} else {
						$response = array(
							'ok'      => true,
							'done'    => false,
							'message' => (string) ( $job['message'] ?? '' ),
							'percent' => (int) ( $job['percent'] ?? 0 ),
							'job'     => $job,
						);
					}
				}
			}
		} catch ( Throwable $e ) {
			$job['phase']   = 'error';
			$job['error']   = $e->getMessage();
			$job['message'] = 'Error: ' . $e->getMessage();
			$this->save_job( $job );
			$response = array(
=======
		$phase = (string) ( $job['phase'] ?? '' );

		try {
			switch ( $phase ) {
				case 'database_init':
					$job = $this->phase_database_init( $job );
					break;
				case 'database':
					$job = $this->phase_database( $job );
					break;
				case 'zip_sql':
					$job = $this->phase_zip_sql( $job );
					break;
				case 'files':
					$job = $this->phase_files( $job );
					break;
				case 'finalize':
					$job = $this->phase_finalize( $job );
					break;
				case 'done':
					return $this->done_payload( $job );
				case 'error':
					return array(
						'ok'    => false,
						'error' => (string) ( $job['error'] ?? 'Export failed.' ),
						'job'   => $job,
					);
				default:
					return array(
						'ok'    => false,
						'error' => 'Unknown export phase: ' . $phase,
					);
			}
		} catch ( Throwable $e ) {
			$job['phase']  = 'error';
			$job['error']  = $e->getMessage();
			$job['message'] = 'Error: ' . $e->getMessage();
			$this->save_job( $job );
			return array(
>>>>>>> Stashed changes
				'ok'    => false,
				'error' => $e->getMessage(),
				'job'   => $job,
			);
<<<<<<< Updated upstream
		} finally {
			if ( is_resource( $lock ) ) {
				flock( $lock, LOCK_UN );
				fclose( $lock );
			}
		}

		return $response;
=======
		}

		$this->save_job( $job );

		if ( 'done' === $job['phase'] ) {
			return $this->done_payload( $job );
		}
		if ( 'error' === $job['phase'] ) {
			return array(
				'ok'    => false,
				'error' => (string) ( $job['error'] ?? 'Export failed.' ),
				'job'   => $job,
			);
		}

		return array(
			'ok'      => true,
			'done'    => false,
			'message' => (string) ( $job['message'] ?? '' ),
			'percent' => (int) ( $job['percent'] ?? 0 ),
			'job'     => $job,
		);
>>>>>>> Stashed changes
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_database_init( array $job ): array {
		global $wpdb;

		$path = (string) $job['sql_path'];
		$fh   = fopen( $path, 'wb' );
		if ( ! $fh ) {
			$job['phase'] = 'error';
			$job['error'] = 'Could not open SQL dump for writing.';
			return $job;
		}

		$prefix = $wpdb->prefix;
		$like   = $wpdb->esc_like( $prefix ) . '%';
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		if ( ! is_array( $tables ) || empty( $tables ) ) {
			fclose( $fh );
			$job['phase'] = 'error';
			$job['error'] = 'No tables found for prefix ' . $prefix;
			return $job;
		}

		fwrite( $fh, "-- UC Site Migrate SQL dump\n" );
		fwrite( $fh, '-- Generated: ' . gmdate( 'c' ) . "\n" );
		fwrite( $fh, '-- Prefix: ' . $prefix . "\n" );
		fwrite( $fh, "SET NAMES utf8mb4;\n" );
		fwrite( $fh, "SET FOREIGN_KEY_CHECKS=0;\n\n" );
		fclose( $fh );

		$job['tables']      = array_values( array_map( 'strval', $tables ) );
		$job['table_index'] = 0;
		$job['phase']       = 'database';
		$job['message']     = sprintf( 'Dumping database (0 / %d tables)…', count( $tables ) );
		$job['percent']     = 5;
		return $job;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_database( array $job ): array {
		$tables = isset( $job['tables'] ) && is_array( $job['tables'] ) ? $job['tables'] : array();
		$index  = (int) ( $job['table_index'] ?? 0 );
		$total  = count( $tables );
		$path   = (string) $job['sql_path'];
		$fh     = fopen( $path, 'ab' );
		if ( ! $fh ) {
			$job['phase'] = 'error';
			$job['error'] = 'Could not append to SQL dump.';
			return $job;
		}

		$deadline = time() + self::STEP_SECONDS;
		$n        = 0;
		while ( $index < $total && $n < self::TABLES_PER_TICK && time() < $deadline ) {
			$this->dump_table( $fh, (string) $tables[ $index ] );
			++$index;
			++$n;
		}
		fclose( $fh );

		$job['table_index'] = $index;
		if ( $index >= $total ) {
			$fh = fopen( $path, 'ab' );
			if ( $fh ) {
				fwrite( $fh, "SET FOREIGN_KEY_CHECKS=1;\n" );
				fclose( $fh );
			}
			$job['phase']   = 'zip_sql';
			$job['message'] = 'Database dump complete. Opening archive…';
			$job['percent'] = 20;
		} else {
			$job['message'] = sprintf( 'Dumping database (%d / %d tables)…', $index, $total );
			$job['percent'] = 5 + (int) floor( ( $index / max( 1, $total ) ) * 15 );
		}
		return $job;
	}

	/**
<<<<<<< Updated upstream
	 * Stream database.sql into the archive. STORE, one pass, resumable.
=======
	 * Create zip and add database.sql + placeholder manifest.
>>>>>>> Stashed changes
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_zip_sql( array $job ): array {
<<<<<<< Updated upstream
		$legacy = $this->legacy_job_error( $job );
		if ( null !== $legacy ) {
			return $legacy;
		}
		if ( ! is_file( (string) $job['sql_path'] ) ) {
			$job['phase'] = 'error';
			$job['error'] = 'Database dump is missing.';
			return $job;
		}

		$this->boot_stream( $job );

		if ( empty( $job['sql_done'] ) ) {
			if ( empty( $job['stream']['current'] ) ) {
				UC_Migrate_Zip_Stream::start( $job['stream'], (string) $job['sql_path'], 'database.sql' );
			}
			UC_Migrate_Zip_Stream::pump(
				$job['stream'],
				microtime( true ) + self::STEP_SECONDS,
				self::STEP_BYTES
			);
			if ( ! empty( $job['stream']['current'] ) ) {
				$pos            = (int) $job['stream']['current']['pos'];
				$job['message'] = sprintf(
					'Adding database dump to archive… %s',
					UC_Migrate_Storage::format_bytes( $pos )
				);
				$job['percent'] = 20;
				return $job;
			}
			$job['sql_done'] = true;
		}

		$job['phase']   = 'files';
		$job['message'] = 'Archiving wp-content files…';
		$job['percent'] = 22;
		return $job;
	}

	/**
	 * BFS over wp-content, appending STORE entries in time-bounded ticks.
	 *
	 * The path queue lives on disk. Keeping it in the job option made every
	 * tick rewrite a huge serialized array, and array_shift on that array is
	 * quadratic.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_files( array $job ): array {
		$legacy = $this->legacy_job_error( $job );
		if ( null !== $legacy ) {
			return $legacy;
		}

		$this->boot_stream( $job );

		if ( empty( $job['queue_seeded'] ) ) {
			$this->seed_queue( $job );
			$job['queue_seeded'] = true;
		}

		if ( empty( $job['files_started_at'] ) ) {
			$job['files_started_at'] = time();
		}

		$deadline    = microtime( true ) + self::STEP_SECONDS;
		$budget      = self::STEP_BYTES;
		$copied      = 0;
		$exclude_aio = ! empty( $job['exclude_aio'] );
		$src_root    = rtrim( WP_CONTENT_DIR, '/\\' );
		$queue_path  = $this->queue_path( $job );

		$read   = fopen( $queue_path, 'rb' );
		$append = fopen( $queue_path, 'ab' );
		if ( ! $read || ! $append ) {
			if ( is_resource( $read ) ) {
				fclose( $read );
			}
			if ( is_resource( $append ) ) {
				fclose( $append );
			}
			$job['phase'] = 'error';
			$job['error'] = 'Could not open export file queue.';
			return $job;
		}

		try {
			if ( 0 !== fseek( $read, (int) ( $job['queue_cursor'] ?? 0 ) ) ) {
				throw new RuntimeException( 'Could not seek export file queue.' );
			}

			while ( microtime( true ) < $deadline && $copied < $budget ) {
				if ( ! empty( $job['stream']['current'] ) ) {
					$n                     = UC_Migrate_Zip_Stream::pump( $job['stream'], $deadline, $budget - $copied );
					$copied               += $n;
					$job['bytes_added']    = (int) ( $job['bytes_added'] ?? 0 ) + $n;
					if ( ! empty( $job['stream']['current'] ) ) {
						break;
					}
					$job['files_added'] = (int) ( $job['files_added'] ?? 0 ) + 1;
					continue;
				}

				$line = fgets( $read );
				if ( false === $line ) {
					fflush( $append );
					clearstatcache( true, $queue_path );
					$pos  = ftell( $read );
					$size = filesize( $queue_path );
					if ( false === $pos || false === $size || $pos >= $size ) {
						$job['queue_cursor'] = false === $pos ? (int) ( $job['queue_cursor'] ?? 0 ) : $pos;
						$job['phase']        = 'finalize';
						break;
					}
					fseek( $read, $pos );
					continue;
				}

				$pos = ftell( $read );
				if ( false !== $pos ) {
					$job['queue_cursor'] = $pos;
				}
				$job['visited'] = (int) ( $job['visited'] ?? 0 ) + 1;

				$rel = rawurldecode( rtrim( $line, "\r\n" ) );
				$rel = ltrim( str_replace( '\\', '/', $rel ), '/' );
				if ( '' === $rel || $this->should_exclude( $rel, $exclude_aio ) ) {
					continue;
				}

				$full = $src_root . '/' . $rel;
				if ( is_dir( $full ) ) {
					$entries = scandir( $full );
					if ( ! is_array( $entries ) ) {
						continue;
					}
					$batch = '';
					$nadd  = 0;
					foreach ( $entries as $entry ) {
						if ( '.' === $entry || '..' === $entry ) {
							continue;
						}
						$child_rel = $rel . '/' . $entry;
						if ( $this->should_exclude( $child_rel, $exclude_aio ) ) {
							continue;
						}
						$batch .= rawurlencode( $child_rel ) . "\n";
						++$nadd;
					}
					if ( '' !== $batch ) {
						$this->write_all( $append, $batch );
						fflush( $append );
						$job['queued'] = (int) ( $job['queued'] ?? 0 ) + $nadd;
					}
					continue;
				}

				if ( ! is_file( $full ) || ! is_readable( $full ) ) {
					continue;
				}

				UC_Migrate_Zip_Stream::start( $job['stream'], $full, 'wp-content/' . $rel );
			}
		} finally {
			fclose( $read );
			fclose( $append );
		}

		return $this->with_file_progress( $job, 'finalize' === ( $job['phase'] ?? '' ) );
	}

	/**
	 * Write manifest.json, close the zip, and move it into exports/.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_finalize( array $job ): array {
		$legacy = $this->legacy_job_error( $job );
		if ( null !== $legacy ) {
			return $legacy;
		}

		$this->boot_stream( $job );

		if ( empty( $job['manifest_added'] ) ) {
			$manifest      = $this->build_manifest( $job );
			$manifest_path = trailingslashit( (string) $job['work_dir'] ) . 'manifest.json';
			file_put_contents(
				$manifest_path,
				wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
			);
			if ( empty( $job['stream']['current'] ) ) {
				UC_Migrate_Zip_Stream::start( $job['stream'], $manifest_path, 'manifest.json' );
			}
			UC_Migrate_Zip_Stream::pump(
				$job['stream'],
				microtime( true ) + self::STEP_SECONDS,
				self::STEP_BYTES
			);
			if ( ! empty( $job['stream']['current'] ) ) {
				$job['message'] = 'Writing manifest…';
				$job['percent'] = 96;
				return $job;
			}
			$job['manifest']       = $manifest;
			$job['manifest_added'] = true;
		}

		UC_Migrate_Zip_Stream::finish( $job['stream'] );

		$final = trailingslashit( UC_Migrate_Storage::exports_dir() ) . (string) $job['zip_name'];
		if ( ! rename( (string) $job['zip_path'], $final ) ) {
			throw new RuntimeException( 'Could not move archive into exports.' );
		}
		$job['zip_path'] = $final;

		$work            = (string) ( $job['work_dir'] ?? '' );
		$job['work_dir'] = '';
		if ( '' !== $work && is_dir( $work ) ) {
			UC_Migrate_Storage::rrmdir( $work );
		}

		clearstatcache( true, $final );
		$bytes = is_file( $final ) ? (int) filesize( $final ) : 0;
		unset( $job['stream'] );
		$job['phase']     = 'done';
		$job['percent']   = 100;
		$job['message']   = sprintf(
			'Export ready: %s (%s)',
			(string) $job['zip_name'],
			UC_Migrate_Storage::format_bytes( $bytes )
		);
		return $job;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array{ok:bool,done:bool,message:string,percent:int,path:string,url:string,manifest?:array,job:array}
	 */
	private function done_payload( array $job ): array {
		return array(
			'ok'       => true,
			'done'     => true,
			'message'  => (string) ( $job['message'] ?? 'Done' ),
			'percent'  => 100,
			'path'     => (string) ( $job['zip_path'] ?? '' ),
			'url'      => trailingslashit( UC_Migrate_Storage::root_url() ) . 'exports/' . (string) ( $job['zip_name'] ?? '' ),
			'manifest' => isset( $job['manifest'] ) && is_array( $job['manifest'] ) ? $job['manifest'] : null,
			'job'      => $job,
		);
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>|null Error job, or null when the job can continue.
	 */
	private function legacy_job_error( array $job ): ?array {
		if ( isset( $job['queue'] ) && empty( $job['stream'] ) ) {
			$job['phase']   = 'error';
			$job['error']   = 'This export used the old packer. Cancel it and start again.';
			$job['message'] = (string) $job['error'];
			return $job;
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 */
	private function boot_stream( array &$job ): void {
		if ( empty( $job['stream'] ) || ! is_array( $job['stream'] ) ) {
			$cd            = trailingslashit( (string) $job['work_dir'] ) . 'central.dir';
			$job['stream'] = UC_Migrate_Zip_Stream::create( (string) $job['zip_path'], $cd );
			return;
		}
		UC_Migrate_Zip_Stream::rewind_to_committed( $job['stream'] );
	}

	/**
	 * @param array<string,mixed> $job Job.
	 */
	private function seed_queue( array &$job ): void {
		$root    = rtrim( WP_CONTENT_DIR, '/\\' );
		$entries = scandir( $root );
		if ( ! is_array( $entries ) ) {
			throw new RuntimeException( 'Could not read wp-content.' );
		}

		$exclude = ! empty( $job['exclude_aio'] );
		$lines   = '';
		$count   = 0;
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			if ( $this->should_exclude( $entry, $exclude ) ) {
				continue;
			}
			$lines .= rawurlencode( $entry ) . "\n";
			++$count;
		}

		$fh = fopen( $this->queue_path( $job ), 'wb' );
		if ( ! $fh ) {
			throw new RuntimeException( 'Could not create export file queue.' );
		}
		try {
			if ( '' !== $lines ) {
				$this->write_all( $fh, $lines );
			}
		} finally {
			fclose( $fh );
		}

		$job['queued']       = $count;
		$job['visited']      = 0;
		$job['queue_cursor'] = 0;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 */
	private function queue_path( array $job ): string {
		return trailingslashit( (string) $job['work_dir'] ) . 'queue.txt';
	}

	/**
	 * @param array<string,mixed> $job      Job.
	 * @param bool                $finishing True when the queue is drained.
	 * @return array<string,mixed>
	 */
	private function with_file_progress( array $job, bool $finishing ): array {
		$elapsed = max( 1, time() - (int) ( $job['files_started_at'] ?? $job['started_at'] ?? time() ) );
		$bytes   = (int) ( $job['bytes_added'] ?? 0 );
		$rate    = (int) floor( $bytes / $elapsed );
		$files   = (int) ( $job['files_added'] ?? 0 );
		$size    = UC_Migrate_Storage::format_bytes( $bytes );
		$speed   = UC_Migrate_Storage::format_bytes( $rate );

		if ( $finishing ) {
			$job['message'] = sprintf( 'Packed %d files (%s, %s/s). Finalizing…', $files, $size, $speed );
			$job['percent'] = 95;
			return $job;
		}

		$visited        = (int) ( $job['visited'] ?? 0 );
		$queued         = (int) ( $job['queued'] ?? 0 );
		$job['message'] = sprintf(
			'Archiving files… %d packed, %d / %d paths (%s, %s/s)',
			$files,
			$visited,
			$queued,
			$size,
			$speed
		);
		$job['percent'] = min( 94, 22 + (int) floor( 70 * ( $visited / max( 1, $queued ) ) ) );
		return $job;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function build_manifest( array $job ): array {
		return array(
=======
		$zip = new ZipArchive();
		if ( true !== $zip->open( (string) $job['zip_path'], ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			$job['phase'] = 'error';
			$job['error'] = 'Could not create zip archive.';
			return $job;
		}

		$zip->addFile( (string) $job['sql_path'], 'database.sql' );

		$manifest = array(
>>>>>>> Stashed changes
			'plugin'       => 'uc-migrate',
			'version'      => UC_MIGRATE_VERSION,
			'created_at'   => gmdate( 'c' ),
			'source_url'   => home_url( '/' ),
			'siteurl'      => site_url( '/' ),
			'table_prefix' => $GLOBALS['wpdb']->prefix,
			'wp_version'   => get_bloginfo( 'version' ),
			'php_version'  => PHP_VERSION,
			'includes'     => array( 'database.sql', 'wp-content/' ),
<<<<<<< Updated upstream
=======
			'status'       => 'in_progress',
		);
		$manifest_path = trailingslashit( (string) $job['work_dir'] ) . 'manifest.json';
		file_put_contents( $manifest_path, wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		$zip->addFile( $manifest_path, 'manifest.json' );
		$zip->close();

		$job['manifest_path'] = $manifest_path;
		$job['phase']         = 'files';
		$job['message']       = 'Archiving wp-content files…';
		$job['percent']       = 22;
		return $job;
	}

	/**
	 * BFS over wp-content, adding files to the zip in short bursts.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_files( array $job ): array {
		$queue       = isset( $job['queue'] ) && is_array( $job['queue'] ) ? $job['queue'] : array();
		$exclude_aio = ! empty( $job['exclude_aio'] );
		$src_root    = rtrim( WP_CONTENT_DIR, '/\\' );
		$deadline    = time() + self::STEP_SECONDS;
		$added       = 0;
		$bytes       = 0;

		$zip = new ZipArchive();
		if ( true !== $zip->open( (string) $job['zip_path'] ) ) {
			$job['phase'] = 'error';
			$job['error'] = 'Could not reopen zip archive.';
			return $job;
		}

		while ( ! empty( $queue ) && time() < $deadline ) {
			$rel = (string) array_shift( $queue );
			$rel = ltrim( str_replace( '\\', '/', $rel ), '/' );
			if ( '' === $rel || $this->should_exclude( $rel, $exclude_aio ) ) {
				continue;
			}

			$full = $src_root . '/' . $rel;
			if ( is_dir( $full ) ) {
				$entries = @scandir( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! is_array( $entries ) ) {
					continue;
				}
				foreach ( $entries as $entry ) {
					if ( '.' === $entry || '..' === $entry ) {
						continue;
					}
					$child_rel = $rel . '/' . $entry;
					if ( $this->should_exclude( $child_rel, $exclude_aio ) ) {
						continue;
					}
					$queue[] = $child_rel;
				}
				continue;
			}

			if ( ! is_file( $full ) || ! is_readable( $full ) ) {
				continue;
			}

			$zip_rel = 'wp-content/' . $rel;
			// Store media as-is (already compressed); faster and avoids gateway pressure.
			$zip->addFile( $full, $zip_rel );
			if ( method_exists( $zip, 'setCompressionName' ) ) {
				$zip->setCompressionName( $zip_rel, ZipArchive::CM_STORE );
			}

			++$added;
			$size = (int) @filesize( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$bytes += max( 0, $size );

			// ZipArchive reads file contents on close() — keep each tick small enough for gateways.
			if ( $size > 16 * 1024 * 1024 || $bytes >= 24 * 1024 * 1024 || $added >= 25 ) {
				break;
			}
		}

		$zip->close();

		$job['queue']       = array_values( $queue );
		$job['files_added'] = (int) ( $job['files_added'] ?? 0 ) + $added;
		$job['bytes_added'] = (int) ( $job['bytes_added'] ?? 0 ) + $bytes;

		if ( empty( $queue ) ) {
			$job['phase']   = 'finalize';
			$job['message'] = sprintf(
				'Packed %d files (%s). Finalizing…',
				(int) $job['files_added'],
				UC_Migrate_Storage::format_bytes( (int) $job['bytes_added'] )
			);
			$job['percent'] = 95;
		} else {
			$job['message'] = sprintf(
				'Archiving files… %d packed, %d paths queued (%s)',
				(int) $job['files_added'],
				count( $queue ),
				UC_Migrate_Storage::format_bytes( (int) $job['bytes_added'] )
			);
			// Asymptotic progress while queue shrinks unpredictably.
			$queued         = count( $queue );
			$done_guess     = (int) $job['files_added'];
			$job['percent'] = min( 94, 22 + (int) floor( 70 * ( $done_guess / max( 1, $done_guess + $queued ) ) ) );
		}

		return $job;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private function phase_finalize( array $job ): array {
		$manifest = array(
			'plugin'       => 'uc-migrate',
			'version'      => UC_MIGRATE_VERSION,
			'created_at'   => gmdate( 'c' ),
			'source_url'   => home_url( '/' ),
			'siteurl'      => site_url( '/' ),
			'table_prefix' => $GLOBALS['wpdb']->prefix,
			'wp_version'   => get_bloginfo( 'version' ),
			'php_version'  => PHP_VERSION,
			'includes'     => array( 'database.sql', 'wp-content/' ),
>>>>>>> Stashed changes
			'file_count'   => (int) ( $job['files_added'] ?? 0 ),
			'bytes_added'  => (int) ( $job['bytes_added'] ?? 0 ),
			'sql_bytes'    => is_file( (string) $job['sql_path'] ) ? (int) filesize( (string) $job['sql_path'] ) : 0,
			'status'       => 'complete',
<<<<<<< Updated upstream
=======
		);

		$manifest_path = isset( $job['manifest_path'] ) ? (string) $job['manifest_path'] : trailingslashit( (string) $job['work_dir'] ) . 'manifest.json';
		file_put_contents( $manifest_path, wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );

		$zip = new ZipArchive();
		if ( true === $zip->open( (string) $job['zip_path'] ) ) {
			$zip->addFile( $manifest_path, 'manifest.json' );
			$zip->close();
		}

		if ( ! empty( $job['work_dir'] ) ) {
			UC_Migrate_Storage::rrmdir( (string) $job['work_dir'] );
		}

		$job['manifest']  = $manifest;
		$job['phase']     = 'done';
		$job['message']   = sprintf(
			'Export ready: %s (%s)',
			(string) $job['zip_name'],
			UC_Migrate_Storage::format_bytes( is_file( (string) $job['zip_path'] ) ? (int) filesize( (string) $job['zip_path'] ) : 0 )
		);
		$job['percent']   = 100;
		$job['work_dir']  = '';
		return $job;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array{ok:bool,done:bool,message:string,percent:int,path:string,url:string,manifest?:array,job:array}
	 */
	private function done_payload( array $job ): array {
		return array(
			'ok'       => true,
			'done'     => true,
			'message'  => (string) ( $job['message'] ?? 'Done' ),
			'percent'  => 100,
			'path'     => (string) ( $job['zip_path'] ?? '' ),
			'url'      => trailingslashit( UC_Migrate_Storage::root_url() ) . 'exports/' . (string) ( $job['zip_name'] ?? '' ),
			'manifest' => isset( $job['manifest'] ) && is_array( $job['manifest'] ) ? $job['manifest'] : null,
			'job'      => $job,
>>>>>>> Stashed changes
		);
	}

	/**
<<<<<<< Updated upstream
	 * @param resource $fh   Handle.
	 */
	private function write_all( $fh, string $data ): void {
		$len = strlen( $data );
		$off = 0;
		while ( $off < $len ) {
			$n = fwrite( $fh, substr( $data, $off ) );
			if ( false === $n || 0 === $n ) {
				throw new RuntimeException( 'Could not write export file queue.' );
			}
			$off += $n;
		}
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return resource|false|null Handle, false when no lock is required, null when another step holds it.
	 */
	private function acquire_lock( array $job ) {
		$dir = (string) ( $job['work_dir'] ?? '' );
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return false;
		}
		$fh = fopen( $dir . '/export.lock', 'c' );
		if ( ! $fh ) {
			throw new RuntimeException( 'Could not lock the export.' );
		}
		if ( ! flock( $fh, LOCK_EX | LOCK_NB ) ) {
			fclose( $fh );
			return null;
		}
		return $fh;
=======
	 * @return string[] Relative paths under wp-content.
	 */
	private function initial_queue(): array {
		$root    = rtrim( WP_CONTENT_DIR, '/\\' );
		$entries = @scandir( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$queue   = array();
		if ( ! is_array( $entries ) ) {
			return $queue;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			if ( $this->should_exclude( $entry, true ) ) {
				continue;
			}
			$queue[] = $entry;
		}
		return $queue;
>>>>>>> Stashed changes
	}

	/**
	 * Dump all tables with the current prefix into an SQL file (blocking helper).
	 *
	 * @return array{ok:bool,error?:string,tables?:int}
	 */
	public function dump_database( string $sql_path ): array {
		global $wpdb;

		$fh = fopen( $sql_path, 'wb' );
		if ( ! $fh ) {
			return array(
				'ok'    => false,
				'error' => 'Could not open SQL dump for writing.',
			);
		}

		$prefix = $wpdb->prefix;
		$like   = $wpdb->esc_like( $prefix ) . '%';
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		if ( ! is_array( $tables ) || empty( $tables ) ) {
			fclose( $fh );
			return array(
				'ok'    => false,
				'error' => 'No tables found for prefix ' . $prefix,
			);
		}

		fwrite( $fh, "-- UC Site Migrate SQL dump\n" );
		fwrite( $fh, '-- Generated: ' . gmdate( 'c' ) . "\n" );
		fwrite( $fh, '-- Prefix: ' . $prefix . "\n" );
		fwrite( $fh, "SET NAMES utf8mb4;\n" );
		fwrite( $fh, "SET FOREIGN_KEY_CHECKS=0;\n\n" );

		foreach ( $tables as $table ) {
			$this->dump_table( $fh, (string) $table );
		}

		fwrite( $fh, "SET FOREIGN_KEY_CHECKS=1;\n" );
		fclose( $fh );

		return array(
			'ok'     => true,
			'tables' => count( $tables ),
		);
	}

	/**
	 * @param resource $fh File handle.
	 */
	private function dump_table( $fh, string $table ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
		if ( ! is_array( $create ) || empty( $create[1] ) ) {
			return;
		}

		fwrite( $fh, "DROP TABLE IF EXISTS `{$table}`;\n" );
		fwrite( $fh, $create[1] . ";\n\n" );

		$offset = 0;
		while ( true ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` LIMIT %d OFFSET %d",
					self::BATCH_ROWS,
					$offset
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				$cols = array();
				$vals = array();
				foreach ( $row as $col => $val ) {
					$cols[] = '`' . str_replace( '`', '``', (string) $col ) . '`';
					if ( null === $val ) {
						$vals[] = 'NULL';
					} else {
						$vals[] = "'" . $this->sql_escape( (string) $val ) . "'";
					}
				}
				fwrite(
					$fh,
					'INSERT INTO `' . $table . '` (' . implode( ',', $cols ) . ') VALUES (' . implode( ',', $vals ) . ");\n"
				);
			}

			$offset += count( $rows );
			if ( count( $rows ) < self::BATCH_ROWS ) {
				break;
			}
		}

		fwrite( $fh, "\n" );
	}

	private function sql_escape( string $value ): string {
		global $wpdb;
		// _real_escape() also swaps every % for a per-request placeholder.
		// That placeholder is only removed when the SQL is executed in the
		// same request, so a dump would store permalink tags as {hash}postname{hash}.
		if ( isset( $wpdb->dbh ) && $wpdb->dbh instanceof mysqli ) {
			return mysqli_real_escape_string( $wpdb->dbh, $value );
		}
		return addslashes( $value );
	}

	private function should_exclude( string $rel, bool $exclude_aio ): bool {
		$parts = preg_split( '#[\\\\/]#', $rel );
		if ( ! is_array( $parts ) ) {
			return false;
		}
		foreach ( $parts as $part ) {
			if ( in_array( $part, $this->exclude_dir_names, true ) ) {
				return true;
			}
		}
		if ( $exclude_aio ) {
			$lower = strtolower( $rel );
			if ( str_contains( $lower, 'all-in-one-wp-migration' ) ) {
				return true;
			}
		}
		if ( str_starts_with( $rel, 'uploads/uc-migrate' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function get_job(): ?array {
		$job = get_option( self::JOB_OPTION, null );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * @param array<string,mixed> $job Job.
	 */
	private function save_job( array $job ): void {
		$job['updated_at'] = time();
		update_option( self::JOB_OPTION, $job, false );
	}

	private function authorize(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden.' ), 403 );
		}
		check_ajax_referer( 'uc_migrate_export', 'nonce' );
	}
}
