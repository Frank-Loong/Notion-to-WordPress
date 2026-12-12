<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Validation_Rules {
	public const API_KEY_MIN_LENGTH  = 30;
	public const API_KEY_MAX_LENGTH  = 80;
	public const API_KEY_PATTERN     = '/^[a-zA-Z0-9_-]+$/';
	public const DATABASE_ID_LENGTH  = 32;
	public const DATABASE_ID_PATTERN = '/^[a-f0-9]{32}$/i';
	public const PAGE_ID_LENGTH      = 32;
	public const PAGE_ID_PATTERN     = '/^[a-f0-9]{32}$/i';
	public const DEBUG_LEVELS        = array( 0, 1, 2, 3, 4 );
	public const ALLOWED_IMAGE_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml' );

	public const SYNC_SCHEDULES = array(
		'manual',
		'ntwp_ten_minutes',
		'hourly',
		'twicedaily',
		'daily',
		'weekly',
		'biweekly',
		'monthly',
	);

	public const SAFE_FILE_EXTENSIONS = array(
		'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico',
		'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf',
		'mp3', 'wav', 'ogg', 'flac', 'm4a',
		'mp4', 'avi', 'mov', 'wmv', 'flv', 'webm',
		'zip', 'rar', '7z', 'tar', 'gz', 'csv', 'json', 'xml',
	);
}
