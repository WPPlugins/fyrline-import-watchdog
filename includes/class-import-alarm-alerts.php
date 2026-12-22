<?php
/**
 * Pure alert/recovery logic.
 *
 * This class never performs I/O: it turns a /v1/status payload plus the stored
 * state into a list of mails to send and the next state. That keeps the
 * one-alert-per-episode rule testable without WordPress, a mail server or a
 * service.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

/**
 * Episode bookkeeping for overdue imports.
 */
final class Import_Alarm_Alerts {

	/** Option holding the alerted episodes. */
	const STATE_OPTION = 'import_alarm_state';

	/** Upper bound on remembered episodes. */
	const MAX_STATE_ENTRIES = 200;

	/**
	 * Build a stable id for one overdue episode.
	 *
	 * The service deadline is derived from the last start/finish and only moves
	 * when a run starts or finishes, so it identifies the episode across checks
	 * even if the service has not created its own alert row yet.
	 *
	 * @param array $schedule One schedule object from /v1/status.
	 * @return string Empty string when the schedule has no deadline.
	 */
	public static function episode_id( $schedule ) {
		$deadline = isset( $schedule['deadline_at'] ) ? (string) $schedule['deadline_at'] : '';
		$id       = isset( $schedule['id'] ) ? (int) $schedule['id'] : 0;
		if ( '' === $deadline || $id <= 0 ) {
			return '';
		}
		return $id . '@' . $deadline;
	}

	/**
	 * Evaluate one status snapshot.
	 *
	 * @param array $status Decoded /v1/status body.
	 * @param array $state  Stored state (schedule id => episode record).
	 * @param int   $now    Current Unix timestamp.
	 * @return array{mails: array, state: array, checked: int, events: array}
	 */
	public static function evaluate( $status, $state, $now ) {
		$now    = (int) $now;
		$state  = is_array( $state ) ? $state : array();
		$mails  = array();
		$events = array();
		$seen   = 0;

		$sites = ( isset( $status['sites'] ) && is_array( $status['sites'] ) ) ? $status['sites'] : array();

		foreach ( $sites as $site ) {
			$site_name = isset( $site['name'] ) ? (string) $site['name'] : '';
			$schedules = ( isset( $site['schedules'] ) && is_array( $site['schedules'] ) ) ? $site['schedules'] : array();

			foreach ( $schedules as $schedule ) {
				$id      = isset( $schedule['id'] ) ? (int) $schedule['id'] : 0;
				$episode = self::episode_id( $schedule );
				if ( $id <= 0 || '' === $episode ) {
					continue;
				}
				$seen++;
				$name    = isset( $schedule['name'] ) ? (string) $schedule['name'] : '';
				$overdue = ! empty( $schedule['overdue'] );
				$known   = isset( $state[ $id ] ) && is_array( $state[ $id ] ) ? $state[ $id ] : null;

				if ( $overdue ) {
					$already_alerted = ( null !== $known && isset( $known['episode'] ) && $known['episode'] === $episode );
					if ( $already_alerted ) {
						continue;
					}
					$state[ $id ] = array(
						'episode'    => $episode,
						'alerted_at' => $now,
						'name'       => $name,
						'site'       => $site_name,
					);
					$mails[]      = self::alert_mail( $site_name, $schedule );
					$events[]     = array( 'schedule_id' => $id, 'kind' => 'alert', 'episode' => $episode );
					continue;
				}

				// Healthy: a recovery is only owed if we alerted for an episode.
				if ( null !== $known && ! empty( $known['episode'] ) ) {
					$mails[]  = self::recovery_mail( $site_name, $schedule, $known );
					$events[] = array( 'schedule_id' => $id, 'kind' => 'recovery', 'episode' => $known['episode'] );
					unset( $state[ $id ] );
				}
			}
		}

		if ( count( $state ) > self::MAX_STATE_ENTRIES ) {
			$state = array_slice( $state, -self::MAX_STATE_ENTRIES, null, true );
		}

		return array(
			'mails'   => $mails,
			'state'   => $state,
			'checked' => $seen,
			'events'  => $events,
		);
	}

	/**
	 * Compose the overdue mail.
	 *
	 * @param string $site     Site name.
	 * @param array  $schedule Schedule object.
	 * @return array
	 */
	private static function alert_mail( $site, $schedule ) {
		$label    = trim( $site . ' / ' . ( isset( $schedule['name'] ) ? $schedule['name'] : '' ), ' /' );
		$deadline = isset( $schedule['deadline_at'] ) ? (string) $schedule['deadline_at'] : '';
		$subject  = sprintf(
			/* translators: %s: site / import label. */
			__( 'Fyrline Import Watchdog: %s is overdue', 'fyrline-import-watchdog' ),
			$label
		);

		$lines = array(
			sprintf(
				/* translators: 1: label, 2: deadline. */
				__( 'The scheduled import "%1$s" did not report a finish by %2$s.', 'fyrline-import-watchdog' ),
				$label,
				$deadline
			),
			'',
			sprintf(
				/* translators: 1: last start, 2: last finish. */
				__( 'Last start: %1$s', 'fyrline-import-watchdog' ),
				! empty( $schedule['last_start_at'] ) ? $schedule['last_start_at'] : __( 'never', 'fyrline-import-watchdog' )
			),
			sprintf(
				/* translators: %s: last finish. */
				__( 'Last finish: %s', 'fyrline-import-watchdog' ),
				! empty( $schedule['last_finish_at'] ) ? $schedule['last_finish_at'] : __( 'never', 'fyrline-import-watchdog' )
			),
			'',
			__( 'This usually means the import cron job stopped running or the import hung. Check the import and your scheduled tasks. You will get one email when it reports a finish again.', 'fyrline-import-watchdog' ),
		);

		return array(
			'kind'    => 'alert',
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		);
	}

	/**
	 * Compose the recovery mail.
	 *
	 * @param string $site     Site name.
	 * @param array  $schedule Current schedule object.
	 * @param array  $known    Prior alerted episode record.
	 * @return array
	 */
	private static function recovery_mail( $site, $schedule, $known ) {
		$label   = trim( $site . ' / ' . ( isset( $schedule['name'] ) ? $schedule['name'] : '' ), ' /' );
		$subject = sprintf(
			/* translators: %s: site / import label. */
			__( 'Fyrline Import Watchdog: %s recovered', 'fyrline-import-watchdog' ),
			$label
		);

		$lines = array(
			sprintf(
				/* translators: %s: label. */
				__( '"%s" reported a finish again.', 'fyrline-import-watchdog' ),
				$label
			),
			'',
			sprintf(
				/* translators: %s: timestamp. */
				__( 'Alert was raised at: %s', 'fyrline-import-watchdog' ),
				gmdate( 'Y-m-d H:i:s', (int) ( isset( $known['alerted_at'] ) ? $known['alerted_at'] : 0 ) ) . ' UTC'
			),
			sprintf(
				/* translators: %s: timestamp or never. */
				__( 'Last finish: %s', 'fyrline-import-watchdog' ),
				! empty( $schedule['last_finish_at'] ) ? $schedule['last_finish_at'] : __( 'never', 'fyrline-import-watchdog' )
			),
			sprintf(
				/* translators: %s: row count. */
				__( 'Rows reported: %s', 'fyrline-import-watchdog' ),
				isset( $schedule['last_finish_count'] ) ? (string) $schedule['last_finish_count'] : '0'
			),
		);

		return array(
			'kind'    => 'recovery',
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		);
	}
}
