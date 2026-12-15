<?php
declare(strict_types=1);

/**
 * Donor profile editing, validated before a parameterized UPDATE.
 * The dashboard authenticates the session and checks CSRF before calling this.
 */
const BDF_PROFILE_GROUPS = ['A+','A-','B+','B-','AB+','AB-','O+','O-'];
const BDF_PROFILE_AVAILABILITY = ['Available','Not Available'];

function bdf_validate_donor_profile(array $input, ?DateTimeImmutable $today = null): array {
    $errors = [];
    $data = [];
    $city = $input['city'] ?? null;
    if (!is_string($city) || strlen(trim($city)) < 2 || strlen(trim($city)) > 100
        || preg_match('/[\x00-\x1F\x7F]/', $city)) {
        $errors[] = 'City must have 2 to 100 characters with no control characters.';
    } else {
        $data['city'] = trim($city);
    }
    $group = $input['blood_group'] ?? null;
    if (!is_string($group) || !in_array($group, BDF_PROFILE_GROUPS, true)) {
        $errors[] = 'Select a valid blood group.';
    } else {
        $data['blood_group'] = $group;
    }
    $availability = $input['availability'] ?? null;
    if (!is_string($availability) || !in_array($availability, BDF_PROFILE_AVAILABILITY, true)) {
        $errors[] = 'Select a valid availability status.';
    } else {
        $data['availability'] = $availability;
    }
    $consent = $input['share_phone_publicly'] ?? null;
    if ($consent !== null && $consent !== '1') {
        $errors[] = 'Invalid phone-sharing preference.';
    } else {
        // Unchecked checkbox revokes consent. Never infer consent from availability.
        $data['share_phone_publicly'] = $consent === '1';
    }
    $donation = $input['last_donation'] ?? '';
    if (!is_string($donation)) {
        $errors[] = 'Invalid donation date.';
    } elseif ($donation === '') {
        $data['last_donation'] = null;
    } else {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $donation);
        $current = $today ?? new DateTimeImmutable('today');
        if (!$date || $date->format('Y-m-d') !== $donation || $date > $current) {
            $errors[] = 'Last donation must be a valid date that is not in the future.';
        } else {
            $data['last_donation'] = $donation;
        }
    }
    return ['errors'=>$errors, 'data'=>$errors ? [] : $data];
}

/** Returns false if the authenticated donor account no longer exists. */
function bdf_update_donor_profile(PDO $pdo, int $donorId, array $validated): bool {
    if ($donorId < 1) throw new InvalidArgumentException('Invalid donor ID.');
    foreach (['city','blood_group','availability','share_phone_publicly','last_donation'] as $key) {
        if (!array_key_exists($key, $validated)) throw new InvalidArgumentException('Missing validated field.');
    }
    $stmt = $pdo->prepare("UPDATE donors SET city=:city,blood_group=:blood_group,
        availability=:availability,share_phone_publicly=:share_phone_publicly,
        last_donation=:last_donation WHERE id=:id");
    $stmt->execute([
        'city'=>$validated['city'],
        'blood_group'=>$validated['blood_group'],
        'availability'=>$validated['availability'],
        'share_phone_publicly'=>$validated['share_phone_publicly'] ? 'true' : 'false',
        'last_donation'=>$validated['last_donation'],
        'id'=>$donorId,
    ]);
    return $stmt->rowCount() === 1;
}
