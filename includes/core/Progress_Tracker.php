<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Progress_Tracker {

	private const CACHE_PREFIX     = 'ntwp_progress_';
	private const CACHE_EXPIRATION = 3600;

	public function createTask( string $taskId, array $taskData ): bool {
		$data   = array_merge( $taskData, array( 'created_at' => time(), 'updated_at' => time(), 'version' => '1.0' ) );
		$result = set_transient( self::CACHE_PREFIX . $taskId, $data, self::CACHE_EXPIRATION );
		if ( ! $result ) {
			Logger::error_log( sprintf( '创建任务进度跟踪失败: %s', $taskId ), 'Progress Tracker' );
		}
		return $result;
	}

	public function updateStatus( string $taskId, string $status ): bool {
		return $this->updateTask( $taskId, array( 'status' => $status ) );
	}

	public function updateProgress( string $taskId, array $progressUpdate ): bool {
		$taskData = $this->getTaskData( $taskId );
		if ( null === $taskData ) {
			return false;
		}
		$newProgress = array_merge( $taskData['progress'] ?? array(), $progressUpdate );
		if ( isset( $newProgress['total'] ) && $newProgress['total'] > 0 ) {
			$newProgress['percentage'] = min( 100, round( ( ( $newProgress['processed'] ?? 0 ) / $newProgress['total'] ) * 100, 2 ) );
		}
		return $this->updateTask( $taskId, array( 'progress' => $newProgress ) );
	}

	public function getProgress( string $taskId ): array {
		$taskData = $this->getTaskData( $taskId );
		if ( null === $taskData ) {
			return array(
				'status'   => 'not_found',
				'error'    => '任务不存在',
				'progress' => array( 'total' => 0, 'processed' => 0, 'percentage' => 0 ),
			);
		}
		return array(
			'id'          => $taskId,
			'status'      => $taskData['status'] ?? 'unknown',
			'operation'   => $taskData['operation'] ?? 'unknown',
			'progress'    => $taskData['progress'] ?? array(),
			'currentStep' => $taskData['currentStep'] ?? 'validate',
			'steps'       => $taskData['steps'] ?? array(),
			'timing'      => $taskData['timing'] ?? array(),
			'metadata'    => $taskData['metadata'] ?? array(),
			'created_at'  => $taskData['created_at'] ?? 0,
			'updated_at'  => $taskData['updated_at'] ?? 0,
			'errors'      => $taskData['errors'] ?? array(),
		);
	}

	public function cleanupExpiredTasks( int $maxAge = 604800 ): int {
		return 0;
	}

	private function getTaskData( string $taskId ): ?array {
		$data = get_transient( self::CACHE_PREFIX . $taskId );
		return is_array( $data ) ? $data : null;
	}

	private function updateTask( string $taskId, array $updates ): bool {
		$taskData = $this->getTaskData( $taskId );
		if ( null === $taskData ) {
			return false;
		}
		$taskData               = array_merge( $taskData, $updates );
		$taskData['updated_at'] = time();
		$success                = set_transient( self::CACHE_PREFIX . $taskId, $taskData, self::CACHE_EXPIRATION );
		if ( $success && isset( $updates['progress'] ) ) {
			do_action( 'notion_to_wordpress_progress_update', $taskId, $taskData );
		}
		return $success;
	}

	public static function create_task( string $operation, int $total_items, array $metadata = array(), ?string $task_id = null ): string {
		if ( empty( $task_id ) ) {
			$task_id = uniqid( 'task_', true );
		}
		( new self() )->createTask(
			$task_id,
			array(
				'id'              => $task_id,
				'operation'       => $operation,
				'total_items'     => $total_items,
				'completed_items' => 0,
				'status'          => 'running',
				'start_time'      => time(),
				'current_status'  => 'Initializing...',
				'metadata'        => $metadata,
				'errors'          => array(),
			)
		);
		return $task_id;
	}

	public static function update_progress( string $task_id, int $completed, string $status = '', array $data = array() ): void {
		$instance     = new self();
		$current_data = $instance->getTaskData( $task_id );
		if ( null === $current_data ) {
			return;
		}
		$total         = (int) ( $current_data['total_items'] ?? 0 );
		$progress_data = array(
			'total'      => $total,
			'processed'  => $completed,
			'percentage' => $total > 0 ? round( ( $completed / $total ) * 100, 2 ) : 0,
			'status'     => 'processing',
			'message'    => $status ?: "Processing {$completed} of {$total} items",
		);
		$instance->updateProgress( $task_id, array_merge( $progress_data, $data ) );
		do_action( 'notion_to_wordpress_progress_update', $task_id, $progress_data );
	}

	public static function complete_task( string $task_id, array $summary = array() ): void {
		$instance     = new self();
		$current_data = $instance->getTaskData( $task_id );
		if ( null === $current_data ) {
			return;
		}
		$total           = (int) ( $current_data['total_items'] ?? 0 );
		$completion_data = array(
			'status'   => 'completed',
			'end_time' => time(),
			'summary'  => $summary,
			'progress' => array(
				'total'      => $total,
				'processed'  => $total,
				'percentage' => 100,
				'status'     => 'completed',
				'message'    => 'Task completed successfully',
			),
		);
		$instance->updateTask( $task_id, $completion_data );
		do_action( 'notion_to_wordpress_task_completed', $task_id, $completion_data );
	}

	public static function get_task_status( string $task_id ): array {
		return ( new self() )->getTaskData( $task_id ) ?? array();
	}
}
