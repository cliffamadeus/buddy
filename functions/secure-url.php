<?php

/**
 * Generates a secure hash for a given ID.
 * Example: 1 becomes "MQ==.a8f9b2..."
 */
function generateSecureId($id) {
    $id = (int)$id;
    
    // 1. Encode the ID in base64
    $encodedId = base64_encode($id);
    
    // 2. Generate a signature using the secret salt
    $signature = hash_hmac('sha256', $encodedId, SECURE_URL_SALT);
    
    // 3. Combine them
    return $encodedId . '.' . $signature;
}

/**
 * Verifies a secure hash and returns the original ID, or false if tampered.
 */
function verifySecureId($secureId) {
    if (empty($secureId)) return false;

    // Split the string by the dot
    $parts = explode('.', $secureId);
    
    // If it doesn't have exactly 2 parts, it's invalid
    if (count($parts) !== 2) {
        return false;
    }
    
    list($encodedId, $providedSignature) = $parts;
    
    // Re-generate the signature based on the provided encoded ID
    $expectedSignature = hash_hmac('sha256', $encodedId, SECURE_URL_SALT);
    
    // Compare securely
    if (hash_equals($expectedSignature, $providedSignature)) {
        // Decode and return the real ID
        return (int)base64_decode($encodedId);
    }
    
    // Tampered URL
    return false;
}
?>