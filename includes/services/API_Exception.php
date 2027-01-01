<?php
declare(strict_types=1);

namespace Foldship\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A failed Notion request. getCode() is the HTTP status, 0 when no response arrived. */
class API_Exception extends \RuntimeException {

	private const RETRYABLE = array( 409, 429, 500, 502, 503, 504, 529 );

	/** @var array<string, mixed> */
	private array $body;
	private ?float $retry_after;

	/** @param array<string, mixed> $body */
	public function __construct( string $message, int $status = 0, array $body = array(), ?float $retry_after = null ) {
		parent::__construct( $message, $status );
		$this->body        = $body;
		$this->retry_after = $retry_after;
	}

	public function is_retryable(): bool {
		return 0 === $this->getCode() || in_array( $this->getCode(), self::RETRYABLE, true );
	}

	/** Notion answers 404 for both "deleted" and "not shared": never proof of deletion. */
	public function is_inaccessible(): bool {
		return in_array( $this->getCode(), array( 403, 404 ), true );
	}

	public function retry_after(): ?float {
		return $this->retry_after;
	}

	/** A page was found where a database was asked for. Notion has no error code for this. */
	public function is_page(): bool {
		return 400 === $this->getCode() && false !== stripos( (string) ( $this->body['message'] ?? '' ), 'is a page, not a database' );
	}

	/** The page is in the trash, where Notion refuses changes. */
	public function is_archived(): bool {
		return 400 === $this->getCode() && false !== stripos( (string) ( $this->body['message'] ?? '' ), 'archived' );
	}

	public function is_multiple_data_sources(): bool {
		return 'multiple_data_sources_for_database' === ( $this->body['additional_data']['error_type'] ?? '' )
			|| false !== stripos( (string) ( $this->body['message'] ?? '' ), 'multiple data sources' );
	}

	/** A view of a database that is somewhere else. Notion has no error code for this. */
	public function is_linked_database(): bool {
		return 400 === $this->getCode() && false !== stripos( (string) ( $this->body['message'] ?? '' ), 'is a linked database' );
	}
}
