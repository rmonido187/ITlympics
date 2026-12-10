<?php

require_once __DIR__ . '/mongo.php';

function mongoApply(PDO $pdo, string $operation, int $documentId): void
{
    switch ($operation) {
        case 'upsert_user':
            mongoWriteUser($pdo, $documentId);
            return;
        case 'upsert_category':
            mongoWriteCategory($pdo, $documentId);
            return;
        case 'delete_category':
            mongoRemove('categories', $documentId);
            return;
        case 'upsert_event':
            mongoWriteEvent($pdo, $documentId);
            return;
        case 'delete_event':
            mongoRemove('events', $documentId);
            return;
        case 'upsert_registration':
            $eventId = mongoWriteRegistration($pdo, $documentId);
            if ($eventId !== null) {
                mongoWriteEvent($pdo, $eventId);
            }
            return;
        case 'upsert_invitation':
            mongoWriteInvitation($pdo, $documentId);
            return;
        case 'delete_invitation':
            mongoRemove('invitation_codes', $documentId);
            return;
        case 'upsert_audit':
            mongoWriteAudit($pdo, $documentId);
            return;
        default:
            throw new RuntimeException('Unknown MongoDB sync operation.');
    }
}

function mongoPersonName(?string $first, ?string $middle, ?string $last): string
{
    $name = trim(($first ?? '') . ' ' . ($middle ?? '') . ' ' . ($last ?? ''));
    $collapsed = preg_replace('/\s+/', ' ', $name);

    return is_string($collapsed) ? $collapsed : $name;
}

function mongoSyncedAt(): MongoDB\BSON\UTCDateTime
{
    return new MongoDB\BSON\UTCDateTime((int) round(microtime(true) * 1000));
}

function mongoWriteUser(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare(
        "SELECT user_id, student_id, first_name, last_name, middle_name, email, password,
                year_level, section, role, account_status, created_at, updated_at
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row) {
        mongoRemove('users', $userId);
        return;
    }

    $name = mongoPersonName($row['first_name'], $row['middle_name'], $row['last_name']);
    mongoReplace('users', mongoUserDocument($row));

    mongoUpdateMany('registrations', ['submitted_by._id' => $userId], [
        'submitted_by.name' => $name,
        'submitted_by.email' => $row['email']
    ]);

    $memberSet = ['members.$[member].name' => $name];
    if ($row['student_id'] !== null && $row['student_id'] !== '') {
        $memberSet['members.$[member].student_id'] = $row['student_id'];
    }

    mongoUpdateMany(
        'registrations',
        ['members.user_id' => $userId],
        $memberSet,
        ['arrayFilters' => [['member.user_id' => $userId]]]
    );

    mongoUpdateMany('events', ['created_by._id' => $userId], [
        'created_by.name' => $name
    ]);

    mongoUpdateMany('invitation_codes', ['used_by._id' => $userId], [
        'used_by.name' => $name
    ]);
}

function mongoWriteCategory(PDO $pdo, int $categoryId): void
{
    $stmt = $pdo->prepare(
        "SELECT category_id, category_name, description, created_at
         FROM categories
         WHERE category_id = ?
         LIMIT 1"
    );
    $stmt->execute([$categoryId]);
    $row = $stmt->fetch();

    if (!$row) {
        mongoRemove('categories', $categoryId);
        return;
    }

    mongoReplace('categories', mongoCategoryDocument($row));
}

function mongoActiveParticipantCount(PDO $pdo, int $eventId): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(rm.member_id)
         FROM registration_members rm
         INNER JOIN registrations r
             ON rm.registration_id = r.registration_id
         INNER JOIN (
             SELECT registration_id, MAX(status_id) AS latest_status_id
             FROM registration_status
             GROUP BY registration_id
         ) latest
             ON latest.registration_id = r.registration_id
         INNER JOIN registration_status current_status
             ON current_status.status_id = latest.latest_status_id
         WHERE r.event_id = ?
           AND r.cancelled_at IS NULL
           AND current_status.status IN ('Pending', 'Approved')"
    );
    $stmt->execute([$eventId]);

    return (int) $stmt->fetchColumn();
}

function mongoWriteEvent(PDO $pdo, int $eventId): void
{
    $stmt = $pdo->prepare(
        "SELECT e.event_id, e.category_id, c.category_name, e.event_name, e.description,
                e.registration_type_allowed, e.min_group_size, e.max_group_size,
                e.participant_limit, e.registration_start, e.registration_end, e.event_date,
                e.venue, e.event_status, e.created_by, e.created_at, e.updated_at,
                u.first_name, u.middle_name, u.last_name
         FROM events e
         INNER JOIN categories c ON c.category_id = e.category_id
         INNER JOIN users u ON u.user_id = e.created_by
         WHERE e.event_id = ?
         LIMIT 1"
    );
    $stmt->execute([$eventId]);
    $row = $stmt->fetch();

    if (!$row) {
        mongoRemove('events', $eventId);
        return;
    }

    mongoReplace('events', mongoEventDocument($row, mongoActiveParticipantCount($pdo, $eventId)));

    mongoUpdateMany('registrations', ['event._id' => $eventId], [
        'event.event_name' => $row['event_name'],
        'event.category_name' => $row['category_name']
    ]);
}

function mongoWriteRegistration(PDO $pdo, int $registrationId): ?int
{
    $stmt = $pdo->prepare(
        "SELECT r.registration_id, r.event_id, r.submitted_by, r.registration_type,
                r.group_name, r.submitted_at, r.cancelled_at,
                e.event_name, c.category_name,
                u.first_name, u.middle_name, u.last_name, u.email
         FROM registrations r
         INNER JOIN events e ON e.event_id = r.event_id
         INNER JOIN categories c ON c.category_id = e.category_id
         INNER JOIN users u ON u.user_id = r.submitted_by
         WHERE r.registration_id = ?
         LIMIT 1"
    );
    $stmt->execute([$registrationId]);
    $row = $stmt->fetch();

    if (!$row) {
        mongoRemove('registrations', $registrationId);
        return null;
    }

    $memberStmt = $pdo->prepare(
        "SELECT rm.user_id, rm.year_level_snapshot, rm.section_snapshot, rm.added_at,
                u.student_id, u.first_name, u.middle_name, u.last_name
         FROM registration_members rm
         INNER JOIN users u ON u.user_id = rm.user_id
         WHERE rm.registration_id = ?
         ORDER BY rm.member_id"
    );
    $memberStmt->execute([$registrationId]);

    $members = [];
    foreach ($memberStmt->fetchAll() as $member) {
        $members[] = mongoMemberDocument($member);
    }

    $statusStmt = $pdo->prepare(
        "SELECT rs.status, rs.remarks, rs.status_date, rs.reviewed_by,
                u.first_name, u.middle_name, u.last_name
         FROM registration_status rs
         LEFT JOIN users u ON u.user_id = rs.reviewed_by
         WHERE rs.registration_id = ?
         ORDER BY rs.status_id"
    );
    $statusStmt->execute([$registrationId]);

    $history = [];
    foreach ($statusStmt->fetchAll() as $status) {
        $history[] = mongoStatusDocument($status);
    }

    mongoReplace('registrations', mongoRegistrationDocument($row, $members, $history));

    return (int) $row['event_id'];
}

function mongoWriteInvitation(PDO $pdo, int $invitationId): void
{
    $stmt = $pdo->prepare(
        "SELECT c.invitation_id, c.code_hash, c.created_at, c.expires_at, c.used_at, c.used_by,
                u.first_name, u.middle_name, u.last_name
         FROM admin_invitation_codes c
         LEFT JOIN users u ON u.user_id = c.used_by
         WHERE c.invitation_id = ?
         LIMIT 1"
    );
    $stmt->execute([$invitationId]);
    $row = $stmt->fetch();

    if (!$row) {
        mongoRemove('invitation_codes', $invitationId);
        return;
    }

    mongoReplace('invitation_codes', mongoInvitationDocument($row));
}

function mongoWriteAudit(PDO $pdo, int $logId): void
{
    $stmt = $pdo->prepare(
        "SELECT log_id, actor_user_id, actor_name, actor_role, action, entity_type,
                entity_id, description, ip_address, created_at
         FROM audit_logs
         WHERE log_id = ?
         LIMIT 1"
    );
    $stmt->execute([$logId]);
    $row = $stmt->fetch();

    if (!$row) {
        mongoRemove('audit_logs', $logId);
        return;
    }

    mongoReplace('audit_logs', mongoAuditDocument($row));
}

function mongoBackfill(PDO $pdo): array
{
    $counts = [];

    $userIds = [];
    $userDocs = [];
    $userRows = $pdo->query(
        "SELECT user_id, student_id, first_name, last_name, middle_name, email, password,
                year_level, section, role, account_status, created_at, updated_at
         FROM users
         ORDER BY user_id"
    );
    foreach ($userRows as $row) {
        $userIds[] = (int) $row['user_id'];
        $userDocs[] = mongoUserDocument($row);
    }
    mongoBulkReplace('users', $userDocs);
    mongoRemoveMissing('users', $userIds);
    $counts['users'] = count($userIds);

    $categoryIds = [];
    $categoryDocs = [];
    $categoryRows = $pdo->query(
        "SELECT category_id, category_name, description, created_at
         FROM categories
         ORDER BY category_id"
    );
    foreach ($categoryRows as $row) {
        $categoryIds[] = (int) $row['category_id'];
        $categoryDocs[] = mongoCategoryDocument($row);
    }
    mongoBulkReplace('categories', $categoryDocs);
    mongoRemoveMissing('categories', $categoryIds);
    $counts['categories'] = count($categoryIds);

    $eventIds = [];
    $eventDocs = [];
    $eventRows = $pdo->query(
        "SELECT e.event_id, e.category_id, c.category_name, e.event_name, e.description,
                e.registration_type_allowed, e.min_group_size, e.max_group_size,
                e.participant_limit, e.registration_start, e.registration_end, e.event_date,
                e.venue, e.event_status, e.created_by, e.created_at, e.updated_at,
                u.first_name, u.middle_name, u.last_name
         FROM events e
         INNER JOIN categories c ON c.category_id = e.category_id
         INNER JOIN users u ON u.user_id = e.created_by
         ORDER BY e.event_id"
    );
    foreach ($eventRows as $row) {
        $eventId = (int) $row['event_id'];
        $eventIds[] = $eventId;
        $eventDocs[] = mongoEventDocument($row, mongoActiveParticipantCount($pdo, $eventId));
    }
    mongoBulkReplace('events', $eventDocs);
    mongoRemoveMissing('events', $eventIds);
    $counts['events'] = count($eventIds);

    $invitationIds = [];
    $invitationDocs = [];
    $invitationRows = $pdo->query(
        "SELECT c.invitation_id, c.code_hash, c.created_at, c.expires_at, c.used_at, c.used_by,
                u.first_name, u.middle_name, u.last_name
         FROM admin_invitation_codes c
         LEFT JOIN users u ON u.user_id = c.used_by
         ORDER BY c.invitation_id"
    );
    foreach ($invitationRows as $row) {
        $invitationIds[] = (int) $row['invitation_id'];
        $invitationDocs[] = mongoInvitationDocument($row);
    }
    mongoBulkReplace('invitation_codes', $invitationDocs);
    mongoRemoveMissing('invitation_codes', $invitationIds);
    $counts['invitation_codes'] = count($invitationIds);

    $membersByRegistration = [];
    $memberRows = $pdo->query(
        "SELECT rm.registration_id, rm.user_id, rm.year_level_snapshot, rm.section_snapshot, rm.added_at,
                u.student_id, u.first_name, u.middle_name, u.last_name
         FROM registration_members rm
         INNER JOIN users u ON u.user_id = rm.user_id
         ORDER BY rm.registration_id, rm.member_id"
    );
    foreach ($memberRows as $member) {
        $membersByRegistration[(int) $member['registration_id']][] = mongoMemberDocument($member);
    }

    $historyByRegistration = [];
    $statusRows = $pdo->query(
        "SELECT rs.registration_id, rs.status, rs.remarks, rs.status_date, rs.reviewed_by,
                u.first_name, u.middle_name, u.last_name
         FROM registration_status rs
         LEFT JOIN users u ON u.user_id = rs.reviewed_by
         ORDER BY rs.registration_id, rs.status_id"
    );
    foreach ($statusRows as $status) {
        $historyByRegistration[(int) $status['registration_id']][] = mongoStatusDocument($status);
    }

    $registrationIds = [];
    $registrationDocs = [];
    $registrationRows = $pdo->query(
        "SELECT r.registration_id, r.event_id, r.submitted_by, r.registration_type,
                r.group_name, r.submitted_at, r.cancelled_at,
                e.event_name, c.category_name,
                u.first_name, u.middle_name, u.last_name, u.email
         FROM registrations r
         INNER JOIN events e ON e.event_id = r.event_id
         INNER JOIN categories c ON c.category_id = e.category_id
         INNER JOIN users u ON u.user_id = r.submitted_by
         ORDER BY r.registration_id"
    );
    foreach ($registrationRows as $row) {
        $registrationId = (int) $row['registration_id'];
        $registrationIds[] = $registrationId;
        $registrationDocs[] = mongoRegistrationDocument(
            $row,
            $membersByRegistration[$registrationId] ?? [],
            $historyByRegistration[$registrationId] ?? []
        );
    }
    mongoBulkReplace('registrations', $registrationDocs);
    mongoRemoveMissing('registrations', $registrationIds);
    $counts['registrations'] = count($registrationIds);

    $auditIds = [];
    $auditDocs = [];
    $auditRows = $pdo->query(
        "SELECT log_id, actor_user_id, actor_name, actor_role, action, entity_type,
                entity_id, description, ip_address, created_at
         FROM audit_logs
         ORDER BY log_id"
    );
    foreach ($auditRows as $row) {
        $auditIds[] = (int) $row['log_id'];
        $auditDocs[] = mongoAuditDocument($row);
    }
    mongoBulkReplace('audit_logs', $auditDocs);
    mongoRemoveMissing('audit_logs', $auditIds);
    $counts['audit_logs'] = count($auditIds);

    return $counts;
}

function mongoRemoveMissing(string $collection, array $ids): void
{
    $keep = array_fill_keys($ids, true);
    $query = new MongoDB\Driver\Query([], ['projection' => ['_id' => 1]]);
    $cursor = mongoManager()->executeQuery(mongoDatabaseName() . '.' . $collection, $query);
    $remove = [];

    foreach ($cursor as $document) {
        $id = (int) $document->_id;
        if (!isset($keep[$id])) {
            $remove[] = $id;
        }
    }

    mongoBulkRemove($collection, $remove);
}

function mongoUserDocument(array $row): array
{
    $document = [
        '_id' => (int) $row['user_id'],
        'first_name' => $row['first_name'],
        'last_name' => $row['last_name'],
        'email' => $row['email'],
        'password' => $row['password'],
        'role' => $row['role'],
        'account_status' => $row['account_status'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'synced_at' => mongoSyncedAt()
    ];

    if ($row['middle_name'] !== null && $row['middle_name'] !== '') {
        $document['middle_name'] = $row['middle_name'];
    }
    if ($row['student_id'] !== null && $row['student_id'] !== '') {
        $document['student_id'] = $row['student_id'];
    }
    if ($row['year_level'] !== null) {
        $document['year_level'] = (int) $row['year_level'];
    }
    if ($row['section'] !== null && $row['section'] !== '') {
        $document['section'] = $row['section'];
    }

    return $document;
}

function mongoCategoryDocument(array $row): array
{
    return [
        '_id' => (int) $row['category_id'],
        'category_name' => $row['category_name'],
        'description' => $row['description'],
        'created_at' => $row['created_at'],
        'synced_at' => mongoSyncedAt()
    ];
}

function mongoEventDocument(array $row, int $activeParticipantCount): array
{
    return [
        '_id' => (int) $row['event_id'],
        'category' => [
            '_id' => (int) $row['category_id'],
            'category_name' => $row['category_name']
        ],
        'event_name' => $row['event_name'],
        'description' => $row['description'],
        'registration_type_allowed' => $row['registration_type_allowed'],
        'min_group_size' => $row['min_group_size'] !== null ? (int) $row['min_group_size'] : null,
        'max_group_size' => $row['max_group_size'] !== null ? (int) $row['max_group_size'] : null,
        'participant_limit' => $row['participant_limit'] !== null ? (int) $row['participant_limit'] : null,
        'active_participant_count' => $activeParticipantCount,
        'registration_start' => $row['registration_start'],
        'registration_end' => $row['registration_end'],
        'event_date' => $row['event_date'],
        'venue' => $row['venue'],
        'event_status' => $row['event_status'],
        'created_by' => [
            '_id' => (int) $row['created_by'],
            'name' => mongoPersonName($row['first_name'], $row['middle_name'], $row['last_name'])
        ],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'synced_at' => mongoSyncedAt()
    ];
}

function mongoMemberDocument(array $member): array
{
    return [
        'user_id' => (int) $member['user_id'],
        'student_id' => $member['student_id'],
        'name' => mongoPersonName($member['first_name'], $member['middle_name'], $member['last_name']),
        'year_level_snapshot' => (int) $member['year_level_snapshot'],
        'section_snapshot' => $member['section_snapshot'],
        'added_at' => $member['added_at']
    ];
}

function mongoStatusDocument(array $status): array
{
    $entry = [
        'status' => $status['status'],
        'remarks' => $status['remarks'],
        'status_date' => $status['status_date'],
        'reviewed_by' => null
    ];

    if ($status['reviewed_by'] !== null) {
        $entry['reviewed_by'] = [
            '_id' => (int) $status['reviewed_by'],
            'name' => mongoPersonName($status['first_name'], $status['middle_name'], $status['last_name'])
        ];
    }

    return $entry;
}

function mongoRegistrationDocument(array $row, array $members, array $history): array
{
    $current = $history === [] ? 'Pending' : $history[count($history) - 1]['status'];

    return [
        '_id' => (int) $row['registration_id'],
        'event' => [
            '_id' => (int) $row['event_id'],
            'event_name' => $row['event_name'],
            'category_name' => $row['category_name']
        ],
        'submitted_by' => [
            '_id' => (int) $row['submitted_by'],
            'name' => mongoPersonName($row['first_name'], $row['middle_name'], $row['last_name']),
            'email' => $row['email']
        ],
        'registration_type' => $row['registration_type'],
        'group_name' => $row['group_name'],
        'members' => $members,
        'status' => $current,
        'status_history' => $history,
        'submitted_at' => $row['submitted_at'],
        'cancelled_at' => $row['cancelled_at'],
        'synced_at' => mongoSyncedAt()
    ];
}

function mongoInvitationDocument(array $row): array
{
    $usedBy = null;
    if ($row['used_by'] !== null) {
        $usedBy = [
            '_id' => (int) $row['used_by'],
            'name' => mongoPersonName($row['first_name'], $row['middle_name'], $row['last_name'])
        ];
    }

    return [
        '_id' => (int) $row['invitation_id'],
        'code_hash' => $row['code_hash'],
        'created_at' => $row['created_at'],
        'expires_at' => $row['expires_at'],
        'used_at' => $row['used_at'],
        'used_by' => $usedBy,
        'synced_at' => mongoSyncedAt()
    ];
}

function mongoAuditDocument(array $row): array
{
    return [
        '_id' => (int) $row['log_id'],
        'actor_user_id' => $row['actor_user_id'] !== null ? (int) $row['actor_user_id'] : null,
        'actor_name' => $row['actor_name'],
        'actor_role' => $row['actor_role'],
        'action' => $row['action'],
        'entity_type' => $row['entity_type'],
        'entity_id' => $row['entity_id'] !== null ? (int) $row['entity_id'] : null,
        'description' => $row['description'],
        'ip_address' => $row['ip_address'],
        'created_at' => $row['created_at'],
        'synced_at' => mongoSyncedAt()
    ];
}
