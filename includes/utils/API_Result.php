<?php
declare(strict_types=1);

namespace NTWP\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class API_Result {
	public bool $success;
	/** @var mixed */
	public $data;
	public ?string $error_type;
	public ?string $error_message;
	public bool $fallback_used;
	public ?string $fallback_strategy;
	public int $retry_count;
	public int $execution_time_ms;
	/** @var array<string, mixed> */
	public array $context;

	/**
	 * @param mixed                $data
	 * @param array<string, mixed> $context
	 */
	public function __construct(
		bool $success,
		$data = null,
		?string $error_type = null,
		?string $error_message = null,
		bool $fallback_used = false,
		?string $fallback_strategy = null,
		int $retry_count = 0,
		int $execution_time_ms = 0,
		array $context = array()
	) {
		$this->success           = $success;
		$this->data              = $data;
		$this->error_type        = $error_type;
		$this->error_message     = $error_message;
		$this->fallback_used     = $fallback_used;
		$this->fallback_strategy = $fallback_strategy;
		$this->retry_count       = $retry_count;
		$this->execution_time_ms = $execution_time_ms;
		$this->context           = $context;
	}

	/**
	 * @param mixed                $data
	 * @param array<string, mixed> $context
	 */
	public static function success( $data = null, bool $fallback_used = false, ?string $fallback_strategy = null, int $retry_count = 0, int $execution_time_ms = 0, array $context = array() ): self {
		return new self( true, $data, null, null, $fallback_used, $fallback_strategy, $retry_count, $execution_time_ms, $context );
	}

	/** @param array<string, mixed> $context */
	public static function failure( string $error_type, string $error_message, int $retry_count = 0, int $execution_time_ms = 0, array $context = array() ): self {
		return new self( false, null, $error_type, $error_message, false, null, $retry_count, $execution_time_ms, $context );
	}

	/**
	 * @param mixed                $data
	 * @param array<string, mixed> $context
	 */
	public static function fallback_success( $data, string $fallback_strategy, int $retry_count = 0, int $execution_time_ms = 0, array $context = array() ): self {
		return new self( true, $data, null, null, true, $fallback_strategy, $retry_count, $execution_time_ms, $context );
	}

	public function is_success(): bool {
		return $this->success;
	}

	/**
	 * @param mixed $default
	 * @return mixed
	 */
	public function get_data( $default = null ) {
		return $this->success ? $this->data : $default;
	}

	public function log_result( string $operation_name, string $log_category = 'API Result' ): void {
		$summary = $this->success
			? sprintf( '%s: 成功', $operation_name )
			: sprintf( '%s: 失败: %s - %s', $operation_name, (string) $this->error_type, (string) $this->error_message );
		if ( $this->success ) {
			\NTWP\Core\Logger::info_log( $summary, $log_category );
		} else {
			\NTWP\Core\Logger::error_log( $summary, $log_category );
		}
	}
}
