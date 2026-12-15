<?php
declare(strict_types=1);

/**
 * Milestone 1A backend only: trusted domain functions. No HTTP endpoints.
 * Future callers MUST enforce session role, CSRF, rate limits and output escaping.
 */
const BDF_GROUPS = ['A+','A-','B+','B-','AB+','AB-','O+','O-'];
const BDF_URGENCIES = ['normal','urgent','critical'];
const BDF_TRANSITIONS = [
    'pending'=>['approved','rejected','cancelled'],
    'approved'=>['fulfilled','expired','cancelled'],
    'rejected'=>[], 'fulfilled'=>[], 'expired'=>[], 'cancelled'=>[],
];

function bdf_validate_request(array $input, ?DateTimeImmutable $now = null): array {
    $errors = []; $data = [];
    foreach (['requester_name'=>120,'hospital_name'=>150,'city'=>100] as $field=>$max) {
        $v = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        if (strlen($v) < 2 || strlen($v) > $max) $errors[$field] = 'Invalid length.';
        else $data[$field] = $v;
    }
    $phone = is_string($input['contact_phone'] ?? null)
        ? preg_replace('/[\\s-]+/', '', $input['contact_phone']) : '';
    if (!preg_match('/^(?:\\+91)?[6-9][0-9]{9}$/D', $phone)) $errors['contact_phone'] = 'Invalid mobile number.';
    else $data['contact_phone'] = $phone;
    $group = $input['blood_group'] ?? null;
    if (!is_string($group) || !in_array($group, BDF_GROUPS, true)) $errors['blood_group'] = 'Invalid group.';
    else $data['blood_group'] = $group;
    $units = $input['units_required'] ?? null;
    if (!(is_int($units) || (is_string($units) && preg_match('/^[0-9]{1,2}$/D', $units)))
        || (int)$units < 1 || (int)$units > 10) $errors['units_required'] = 'Invalid units.';
    else $data['units_required'] = (int)$units;
    $urgency = $input['urgency'] ?? null;
    if (!is_string($urgency) || !in_array($urgency, BDF_URGENCIES, true)) $errors['urgency'] = 'Invalid urgency.';
    else $data['urgency'] = $urgency;
    $notes = $input['notes'] ?? '';
    if (!is_string($notes) || strlen($notes) > 1000) $errors['notes'] = 'Invalid notes.';
    else $data['notes'] = trim($notes) === '' ? null : trim($notes);
    $tz = new DateTimeZone('Asia/Kolkata');
    $raw = $input['needed_by'] ?? null;
    $date = is_string($raw) ? DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $raw, $tz) : false;
    $now = $now ?? new DateTimeImmutable('now', $tz);
    if (!$date || $date->format('Y-m-d\\TH:i') !== $raw || $date <= $now
        || $date > $now->modify('+30 days')) $errors['needed_by'] = 'Invalid future time.';
    else $data['needed_by'] = $date->format(DateTimeInterface::ATOM);
    return ['errors'=>$errors,'data'=>$data];
}

/** Create pending request once per server-generated random 64-hex idempotency key. */
function bdf_create_request(PDO $pdo, array $data, string $key): int {
    if (!preg_match('/^[0-9a-f]{64}$/D', $key)) throw new InvalidArgumentException('Invalid key.');
    foreach (['requester_name','contact_phone','blood_group','units_required','hospital_name','city','needed_by','urgency','notes'] as $field) {
        if (!array_key_exists($field, $data)) throw new InvalidArgumentException('Missing validated data.');
    }
    $pdo->beginTransaction();
    try {
        $sql = 'INSERT INTO blood_requests
            (requester_name, contact_phone, blood_group, units_required, hospital_name, city, needed_by, urgency, notes, submission_key)
            VALUES (:requester_name, :contact_phone, :blood_group, :units_required, :hospital_name, :city, :needed_by, :urgency, :notes, :submission_key)
            ON CONFLICT (submission_key) DO NOTHING RETURNING id';
        $insert = $pdo->prepare($sql);
        $insert->execute($data + ['submission_key'=>$key]);
        $created = $insert->fetchColumn();
        if ($created !== false) {
            $id = (int)$created;
            $event = $pdo->prepare("INSERT INTO blood_request_events(request_id,old_status,new_status) VALUES(:id,NULL,'pending')");
            $event->execute(['id'=>$id]);
        } else {
            $find = $pdo->prepare('SELECT id FROM blood_requests WHERE submission_key=:key');
            $find->execute(['key'=>$key]);
            $id = (int)$find->fetchColumn();
            if ($id < 1) throw new RuntimeException('Duplicate lookup failed.');
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Caller must be an authenticated administrator; atomic status and audit update. */
function bdf_change_request_status(PDO $pdo, int $id, int $adminId, string $next, ?string $reason = null, ?string $expectedStatus = null): bool {
    if ($id < 1 || $adminId < 1 || !array_key_exists($next, BDF_TRANSITIONS)
        || ($reason !== null && strlen($reason) > 500)) throw new InvalidArgumentException('Invalid transition input.');
    $pdo->beginTransaction();
    try {
        $load = $pdo->prepare('SELECT status,needed_by FROM blood_requests WHERE id=:id FOR UPDATE');
        $load->execute(['id'=>$id]);
        $current = $load->fetch(PDO::FETCH_ASSOC);
        if (!$current) { $pdo->rollBack(); return false; }
        $old = $current['status'];
        if ($expectedStatus !== null && $expectedStatus !== $old)
            throw new DomainException('Request status changed. Reload and review again.');
        if (!in_array($next, BDF_TRANSITIONS[$old] ?? [], true))
            throw new DomainException('Illegal status transition.');
        if ($next === 'approved' && new DateTimeImmutable($current['needed_by']) <= new DateTimeImmutable())
            throw new DomainException('Request is expired.');
        $closed = in_array($next, ['rejected','fulfilled','expired','cancelled'], true);
        $update = $pdo->prepare('UPDATE blood_requests SET status=:status,updated_at=now(),reviewed_by=:admin,
            reviewed_at=CASE WHEN :approve = 1 THEN now() ELSE reviewed_at END,
            closed_at=CASE WHEN :closed = 1 THEN now() ELSE NULL END WHERE id=:id');
        $update->execute(['status'=>$next,'admin'=>$adminId,
            'approve'=>$next === 'approved' ? 1 : 0,'closed'=>$closed ? 1 : 0,'id'=>$id]);
        $event = $pdo->prepare('INSERT INTO blood_request_events(request_id,admin_id,old_status,new_status,reason)
            VALUES(:id,:admin,:old,:new,:reason)');
        $event->execute(['id'=>$id,'admin'=>$adminId,'old'=>$old,'new'=>$next,'reason'=>$reason]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Public projection excludes requester identity, phone, notes and submission key. */
function bdf_public_requests(PDO $pdo, int $limit = 50): array {
    if ($limit < 1 || $limit > 100) throw new InvalidArgumentException('Invalid limit.');
    $stmt = $pdo->prepare("SELECT id,blood_group,units_required,hospital_name,city,needed_by,urgency,created_at
        FROM blood_requests WHERE status='approved' AND needed_by > now()
        ORDER BY needed_by ASC,id ASC LIMIT :limit");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
