<?php
require_once __DIR__ . '/../includes/student_auth.php';
campusMateRequireStudent('study-groups');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/../config/db.php';

function studyGroupPageEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$studentId = (int)$_SESSION['student_db_id'];
$groupId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$group = null;
$members = [];

if ($groupId && $groupId > 0) {
    $groupStmt = mysqli_prepare(
        $conn,
        'SELECT g.group_id, g.created_by_student, g.title, g.description,
                g.meeting_details, g.max_members, g.created_at,
                c.course_code, c.course_name, c.semester, s.name AS creator_name
         FROM study_groups g
         INNER JOIN courses c ON c.course_id = g.course_id
         INNER JOIN students s ON s.student_db_id = g.created_by_student
         WHERE g.group_id = ?
         LIMIT 1'
    );
    mysqli_stmt_bind_param($groupStmt, 'i', $groupId);
    mysqli_stmt_execute($groupStmt);
    $group = mysqli_fetch_assoc(mysqli_stmt_get_result($groupStmt)) ?: null;
    mysqli_stmt_close($groupStmt);
}

$isMember = false;
if ($group) {
    $membershipStmt = mysqli_prepare(
        $conn,
        'SELECT 1
         FROM study_group_members
         WHERE group_id = ? AND student_db_id = ?
         LIMIT 1'
    );
    mysqli_stmt_bind_param($membershipStmt, 'ii', $groupId, $studentId);
    mysqli_stmt_execute($membershipStmt);
    $isMember = (bool)mysqli_fetch_assoc(
        mysqli_stmt_get_result($membershipStmt)
    );
    mysqli_stmt_close($membershipStmt);
}

if ($group && $isMember) {
    $membersStmt = mysqli_prepare(
        $conn,
        'SELECT m.student_db_id, m.joined_at, s.name
         FROM study_group_members m
         INNER JOIN students s ON s.student_db_id = m.student_db_id
         WHERE m.group_id = ?
         ORDER BY CASE WHEN m.student_db_id = ? THEN 0 ELSE 1 END, s.name'
    );
    mysqli_stmt_bind_param($membersStmt, 'ii', $groupId, $studentId);
    mysqli_stmt_execute($membersStmt);
    $membersResult = mysqli_stmt_get_result($membersStmt);
    while ($member = mysqli_fetch_assoc($membersResult)) {
        $members[] = $member;
    }
    mysqli_stmt_close($membersStmt);
} else {
    http_response_code(404);
}

$flash = $_SESSION['study_groups_flash'] ?? null;
unset($_SESSION['study_groups_flash']);

include __DIR__ . '/../includes/header.php';
?>

<main class="private-study-group-page">
    <?php if (!$group || !$isMember): ?>
        <section class="private-study-group-card private-study-group-not-found">
            <span aria-hidden="true">🔒</span>
            <h1>Private group not found</h1>
            <p>This group does not exist, or you are not a member.</p>
            <a class="private-study-group-button" href="study_groups.php">
                Browse study groups
            </a>
        </section>
    <?php else: ?>
        <a class="private-study-group-back" href="study_groups.php">
            &larr; All study groups
        </a>

        <?php if ($flash): ?>
            <div class="private-study-group-flash" role="status">
                <?= studyGroupPageEscape($flash) ?>
            </div>
        <?php endif; ?>

        <section class="private-study-group-card">
            <span class="private-study-group-course">
                <?= studyGroupPageEscape($group['course_code'] . ' — ' . $group['course_name']) ?>
                <?php if (!empty($group['semester'])): ?>
                    · Semester <?= studyGroupPageEscape($group['semester']) ?>
                <?php endif; ?>
            </span>
            <h1><?= studyGroupPageEscape($group['title']) ?></h1>
            <p class="private-study-group-organizer">
                Organized by <?= studyGroupPageEscape($group['creator_name']) ?>
                · Created <?= studyGroupPageEscape(date('M d, Y', strtotime($group['created_at']))) ?>
            </p>

            <?php if (!empty($group['description'])): ?>
                <div class="private-study-group-description">
                    <?= nl2br(studyGroupPageEscape($group['description'])) ?>
                </div>
            <?php endif; ?>

            <div class="private-study-group-meeting">
                <h2>Meeting details</h2>
                <?php if (!empty($group['meeting_details'])): ?>
                    <p><?= nl2br(studyGroupPageEscape($group['meeting_details'])) ?></p>
                <?php else: ?>
                    <p>The group organizer has not added meeting details yet.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="private-study-group-card private-study-group-members">
            <div class="private-study-group-members-heading">
                <div>
                    <h2>Group members</h2>
                    <p>
                        <?= count($members) ?> of <?= (int)$group['max_members'] ?> members
                    </p>
                </div>
            </div>

            <ul>
                <?php foreach ($members as $member): ?>
                    <?php $isOrganizer = (int)$member['student_db_id'] === (int)$group['created_by_student']; ?>
                    <li>
                        <span class="private-study-group-member-icon" aria-hidden="true">
                            <?= $isOrganizer ? '⭐' : '👤' ?>
                        </span>
                        <span class="private-study-group-member-name">
                            <?= studyGroupPageEscape($member['name']) ?>
                            <?php if ($isOrganizer): ?>
                                <span class="private-study-group-organizer-badge">Organizer</span>
                            <?php endif; ?>
                        </span>
                        <span class="private-study-group-joined">
                            Joined <?= studyGroupPageEscape(date('M d, Y', strtotime($member['joined_at']))) ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</main>

<style>
    .private-study-group-page {
        width: min(850px, 92%);
        min-height: 55vh;
        margin: 45px auto 60px;
    }

    .private-study-group-back {
        display: inline-block;
        margin-bottom: 16px;
        color: #4f46e5;
        font-weight: 650;
        text-decoration: none;
    }

    .private-study-group-card {
        padding: 25px;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 8px 24px rgba(31, 41, 55, .05);
    }

    .private-study-group-card + .private-study-group-card {
        margin-top: 18px;
    }

    .private-study-group-course {
        color: #4f46e5;
        font-size: 13px;
        font-weight: 700;
    }

    .private-study-group-card h1 {
        margin: 10px 0 6px;
        color: #172554;
        font-size: clamp(26px, 5vw, 36px);
    }

    .private-study-group-organizer,
    .private-study-group-members-heading p {
        margin: 0;
        color: #64748b;
        font-size: 13px;
    }

    .private-study-group-description {
        margin-top: 20px;
        color: #475569;
        line-height: 1.7;
    }

    .private-study-group-meeting {
        margin-top: 24px;
        padding: 17px;
        border-radius: 10px;
        background: #f8fafc;
    }

    .private-study-group-meeting h2,
    .private-study-group-members-heading h2 {
        margin: 0 0 7px;
        color: #172554;
        font-size: 18px;
    }

    .private-study-group-meeting p {
        margin: 0;
        color: #475569;
        line-height: 1.7;
    }

    .private-study-group-members-heading {
        margin-bottom: 15px;
    }

    .private-study-group-members ul {
        padding: 0;
        margin: 0;
        list-style: none;
    }

    .private-study-group-members li {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 13px 0;
        border-top: 1px solid #e2e8f0;
    }

    .private-study-group-member-icon {
        display: grid;
        flex: 0 0 38px;
        width: 38px;
        height: 38px;
        place-items: center;
        border-radius: 50%;
        background: #eef2ff;
    }

    .private-study-group-member-name {
        color: #1e293b;
        font-weight: 650;
    }

    .private-study-group-organizer-badge {
        display: inline-block;
        padding: 3px 7px;
        margin-left: 5px;
        border-radius: 999px;
        background: #fef3c7;
        color: #92400e;
        font-size: 11px;
        font-weight: 650;
    }

    .private-study-group-joined {
        margin-left: auto;
        color: #64748b;
        font-size: 12px;
    }

    .private-study-group-not-found {
        text-align: center;
    }

    .private-study-group-not-found > span {
        font-size: 34px;
    }

    .private-study-group-not-found p {
        margin-bottom: 20px;
        color: #64748b;
    }

    .private-study-group-button {
        display: inline-flex;
        padding: 10px 15px;
        border-radius: 8px;
        background: #4f46e5;
        color: #fff;
        font-weight: 650;
        text-decoration: none;
    }

    .private-study-group-flash {
        padding: 12px 15px;
        margin-bottom: 16px;
        border-radius: 9px;
        background: #dcfce7;
        color: #166534;
    }

    @media (max-width: 600px) {
        .private-study-group-members li {
            align-items: flex-start;
            flex-wrap: wrap;
        }

        .private-study-group-joined {
            width: 100%;
            margin-left: 50px;
        }

        .private-study-group-card {
            padding: 19px;
        }

    }
</style>

<?php include __DIR__ . '/../includes/footer.php'; ?>
