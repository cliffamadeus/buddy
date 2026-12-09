<?php
// functions/course_plan.php

/**
 * Evaluates if a student is eligible to take a specific subject based on prerequisites and rules.
 * 
 * @param PDO $pdo
 * @param int $studentId
 * @param string $studentYearLevel (e.g., '1st Year', '3rd Year')
 * @param int $subjectId The ID of the subject being evaluated
 * @param array $studentGradeMap Array of [subject_id => grade] for the student
 * @param array $allMajorSubjectIds Array of subject_ids that are flagged as 'major'
 * @return bool True if eligible, false otherwise.
 */
function isStudentEligible($pdo, $studentId, $studentYearLevel, $subjectId, $studentGradeMap, $allMajorSubjectIds) {
    
    // 1. Check Specific Subject Prerequisites
    $stmt = $pdo->prepare("
        SELECT prerequisite_subject_id 
        FROM subject_prerequisites 
        WHERE subject_id = ?
    ");
    $stmt->execute([$subjectId]);
    $prereqIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($prereqIds as $reqId) {
        $reqGrade = $studentGradeMap[$reqId] ?? null;
        // If the student hasn't taken it or failed it, they are not eligible
        if ($reqGrade === null || (float)$reqGrade > 3.00) {
            return false;
        }
    }

    // 2. Check Advanced Rules (subject_rules table)
    $stmt = $pdo->prepare("
        SELECT rule_type, rule_value 
        FROM subject_rules 
        WHERE subject_id = ?
    ");
    $stmt->execute([$subjectId]);
    $rule = $stmt->fetch();

    if ($rule) {
        if ($rule['rule_type'] === 'year_standing') {
            $yearRank = ['1st Year' => 1, '2nd Year' => 2, '3rd Year' => 3, '4th Year' => 4];
            $currentRank = $yearRank[$studentYearLevel] ?? 1;

            if ($rule['rule_value'] === '3rd year standing' && $currentRank < 3) {
                return false;
            }
            if ($rule['rule_value'] === '4th year standing' && $currentRank < 4) {
                return false;
            }
        }

        if ($rule['rule_type'] === 'major_requirement') {
            // If rule is 'every major subject is passed'
            foreach ($allMajorSubjectIds as $majorId) {
                $majorGrade = $studentGradeMap[$majorId] ?? null;
                if ($majorGrade === null || (float)$majorGrade > 3.00) {
                    return false; // Student has not passed all majors
                }
            }
        }
    }

    // If no rules or prerequisites failed, the student is eligible
    return true;
}

?>