<?php
function hashLoginSubject(string $type, string $value, string $key): string
{
	return hash_hmac('sha256', $type . ':' . $value, $key);
}

function getLoginRateLimitKey(bool $localDevelopment): ?string
{
	$key = getenv('RANSA_RATE_LIMIT_KEY');
	if ($key !== false && strlen($key) >= 32) return $key;
	return $localDevelopment ? hash('sha256', 'ransa-local-rate-limit:' . __DIR__) : null;
}

function areLoginSubjectsBlocked($dbmy, array $subjects): ?bool
{
	$conditions = [];
	$parameters = [];
	foreach ($subjects as $subject) {
		if (!isset($subject[0], $subject[1]) || !in_array($subject[0], ['account', 'ip', 'mfa'], true)) {
			return null;
		}
		$conditions[] = '(subject_type = ? AND subject_hash = ?)';
		$parameters[] = $subject[0];
		$parameters[] = $subject[1];
	}
	if (!$conditions) {
		return null;
	}

	$result = $dbmy->Execute(
		'SELECT 1 FROM login_attempts WHERE locked_until > NOW() AND (' .
		implode(' OR ', $conditions) . ') LIMIT 1',
		$parameters
	);
	return $result === false ? null : !$result->EOF;
}

function recordLoginFailure($dbmy, string $type, string $hash): bool
{
	if (!in_array($type, ['account', 'ip', 'mfa'], true)) {
		return false;
	}

	$result = $dbmy->Execute(
		'INSERT INTO login_attempts
			(subject_type, subject_hash, failed_attempts, window_started_at, last_attempt_at)
		VALUES (?, ?, 1, NOW(), NOW())
		ON DUPLICATE KEY UPDATE
			failed_attempts = IF(
				(locked_until IS NOT NULL AND locked_until <= NOW()) OR
				last_attempt_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE),
				1,
				failed_attempts + 1
			),
			window_started_at = IF(
				(locked_until IS NOT NULL AND locked_until <= NOW()) OR
				last_attempt_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE),
				NOW(),
				window_started_at
			),
			locked_until = IF(failed_attempts >= 5, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NULL),
			last_attempt_at = NOW()',
		array($type, $hash)
	);
	return $result !== false;
}

function clearLoginFailure($dbmy, string $type, string $hash): bool
{
	if (!in_array($type, ['account', 'ip', 'mfa'], true)) {
		return false;
	}

	return $dbmy->Execute(
		'DELETE FROM login_attempts WHERE subject_type = ? AND subject_hash = ?',
		array($type, $hash)
	) !== false;
}
