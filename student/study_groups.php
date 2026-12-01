<?php
require_once __DIR__ . '/../includes/student_auth.php';
campusMateRequireStudent('study-groups');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/../config/db.php';

function studyGroupsEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function studyGroupsRedirect(): void
{
    header('Location: study_groups.php');
    exit;
}

function studyGroupsPrivatePageRedirect(int $groupId): void
{
    header('Location: study_group.php?id=' . $groupId);
    exit;
}

$studentId = (int)$_SESSION['student_db_id'];
if (empty($_SESSION['study_groups_csrf'])) {
    $_SESSION['study_groups_csrf'] = bin2hex(random_bytes(32));
}

$coursesResult = mysqli_query(
    $conn,
    'SELECT course_id, course_code, course_name, semester
     FROM courses
     ORDER BY course_code'
);
$courses = mysqli_fetch_all($coursesResult, MYSQLI_ASSOC);
$courseIds = array_map('intval', array_column($courses, 'course_id'));

$error = '';
$values = [
    'course_id' => '',
    'title' => '',
    'description' => '',
    'meeting_details' => '',
    'max_members' => '6',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (
        !is_string($submittedToken)
        || !hash_equals($_SESSION['study_groups_csrf'], $submittedToken)
    ) {
        http_response_code(400);
        exit('Invalid form token. Refresh the page and try again.');
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $groupId = filter_var($_POST['group_id'] ?? '', FILTER_VALIDATE_INT);

    if ($action === 'create_group') {
        foreach (array_keys($values) as $field) {
            $values[$field] = trim(
                is_string($_POST[$field] ?? null) ? $_POST[$field] : ''
            );
        }

        $courseId = filter_var($values['course_id'], FILTER_VALIDATE_INT);
        $maxMembers = filter_var($values['max_members'], FILTER_VALIDATE_INT);

        if ($courseId === false || !in_array($courseId, $courseIds, true)) {
            $error = 'Choose a valid course.';
        } elseif ($values['title'] === '' || strlen($values['title']) > 150) {
            $error = 'Group name is required and must be 150 characters or fewer.';
        } elseif (strlen($values['description']) > 2000) {
            $error = 'Description must be 2,000 characters or fewer.';
        } elseif (strlen($values['meeting_details']) > 250) {
            $error = 'Meeting details must be 250 characters or fewer.';
        } elseif ($maxMembers === false || $maxMembers < 2 || $maxMembers > 50) {
            $error = 'Group size must be between 2 and 50 students.';
        } else {
            mysqli_begin_transaction($conn);
            try {
                $createStmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO study_groups
                        (course_id, created_by_student, title, description,
                         meeting_details, max_members)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $description = $values['description'] === ''
                    ? null
                    : $values['description'];
                $meetingDetails = $values['meeting_details'] === ''
                    ? null
                    : $values['meeting_details'];
                mysqli_stmt_bind_param(
                    $createStmt,
                    'iisssi',
                    $courseId,
                    $studentId,
                    $values['title'],
                    $description,
                    $meetingDetails,
                    $maxMembers
                );
                mysqli_stmt_execute($createStmt);
                $newGroupId = mysqli_insert_id($conn);
                mysqli_stmt_close($createStmt);

                $memberStmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO study_group_members (group_id, student_db_id)
                     VALUES (?, ?)'
                );
                mysqli_stmt_bind_param(
                    $memberStmt,
                    'ii',
                    $newGroupId,
                    $studentId
                );
                mysqli_stmt_execute($memberStmt);
                mysqli_stmt_close($memberStmt);
                mysqli_commit($conn);
            } catch (Throwable $exception) {
                mysqli_rollback($conn);
                throw $exception;
            }

            $_SESSION['study_groups_flash'] = 'Your study group was created.';
            studyGroupsPrivatePageRedirect($newGroupId);
        }
    } elseif ($action === 'join_group' && $groupId && $groupId > 0) {
        mysqli_begin_transaction($conn);
        try {
            $groupStmt = mysqli_prepare(
                $conn,
                'SELECT max_members
                 FROM study_groups
                 WHERE group_id = ?
                 FOR UPDATE'
            );
            mysqli_stmt_bind_param($groupStmt, 'i', $groupId);
            mysqli_stmt_execute($groupStmt);
            $group = mysqli_fetch_assoc(mysqli_stmt_get_result($groupStmt));
            mysqli_stmt_close($groupStmt);

            if (!$group) {
                $error = 'This study group is no longer available.';
            } else {
                $memberCheckStmt = mysqli_prepare(
                    $conn,
                    'SELECT 1 FROM study_group_members
                     WHERE group_id = ? AND student_db_id = ?
                     LIMIT 1'
                );
                mysqli_stmt_bind_param(
                    $memberCheckStmt,
                    'ii',
                    $groupId,
                    $studentId
                );
                mysqli_stmt_execute($memberCheckStmt);
                $alreadyJoined = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($memberCheckStmt)
                );
                mysqli_stmt_close($memberCheckStmt);

                if ($alreadyJoined) {
                    $error = 'You have already joined this group.';
                } else {
                    $countStmt = mysqli_prepare(
                        $conn,
                        'SELECT COUNT(*) AS member_count
                         FROM study_group_members
                         WHERE group_id = ?'
                    );
                    mysqli_stmt_bind_param($countStmt, 'i', $groupId);
                    mysqli_stmt_execute($countStmt);
                    $memberCount = (int)mysqli_fetch_assoc(
                        mysqli_stmt_get_result($countStmt)
                    )['member_count'];
                    mysqli_stmt_close($countStmt);

                    if ($memberCount >= (int)$group['max_members']) {
                        $error = 'This study group is full.';
                    } else {
                        $joinStmt = mysqli_prepare(
                            $conn,
                            'INSERT INTO study_group_members
                                (group_id, student_db_id)
                             VALUES (?, ?)'
                        );
                        mysqli_stmt_bind_param(
                            $joinStmt,
                            'ii',
                            $groupId,
                            $studentId
                        );
                        mysqli_stmt_execute($joinStmt);
                        mysqli_stmt_close($joinStmt);
                    }
                }
            }
            mysqli_commit($conn);
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            throw $exception;
        }

        if ($error === '') {
            $_SESSION['study_groups_flash'] = 'You joined the study group.';
            studyGroupsPrivatePageRedirect($groupId);
        }
    } elseif ($action === 'leave_group' && $groupId && $groupId > 0) {
        $ownerStmt = mysqli_prepare(
            $conn,
            'SELECT created_by_student
             FROM study_groups
             WHERE group_id = ?
             LIMIT 1'
        );
        mysqli_stmt_bind_param($ownerStmt, 'i', $groupId);
        mysqli_stmt_execute($ownerStmt);
        $group = mysqli_fetch_assoc(mysqli_stmt_get_result($ownerStmt));
        mysqli_stmt_close($ownerStmt);

        if (!$group) {
            $error = 'This study group is no longer available.';
        } elseif ((int)$group['created_by_student'] === $studentId) {
            $error = 'As the group creator, delete the group if you no longer want to host it.';
        } else {
            $leaveStmt = mysqli_prepare(
                $conn,
                'DELETE FROM study_group_members
                 WHERE group_id = ? AND student_db_id = ?'
            );
            mysqli_stmt_bind_param($leaveStmt, 'ii', $groupId, $studentId);
            mysqli_stmt_execute($leaveStmt);
            $leftGroup = mysqli_stmt_affected_rows($leaveStmt) === 1;
            mysqli_stmt_close($leaveStmt);
            $_SESSION['study_groups_flash'] = $leftGroup
                ? 'You left the study group.'
                : 'You were not a member of this group.';
            studyGroupsRedirect();
        }
    } elseif ($action === 'delete_group' && $groupId && $groupId > 0) {
        $deleteStmt = mysqli_prepare(
            $conn,
            'DELETE FROM study_groups
             WHERE group_id = ? AND created_by_student = ?'
        );
        mysqli_stmt_bind_param($deleteStmt, 'ii', $groupId, $studentId);
        mysqli_stmt_execute($deleteStmt);
        $deleted = mysqli_stmt_affected_rows($deleteStmt) === 1;
        mysqli_stmt_close($deleteStmt);
        $_SESSION['study_groups_flash'] = $deleted
            ? 'Your study group was deleted.'
            : 'The group was not found or you do not own it.';
        studyGroupsRedirect();
    } else {
        $error = 'Choose a valid study group action.';
    }
}

$flash = $_SESSION['study_groups_flash'] ?? null;
unset($_SESSION['study_groups_flash']);

$courseFilter = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);
$courseFilter = $courseFilter && $courseFilter > 0 ? $courseFilter : 0;
$search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$searchPattern = '%' . $search . '%';

$groupsStmt = mysqli_prepare(
    $conn,
    'SELECT g.group_id, g.course_id, g.created_by_student, g.title,
            g.description, g.meeting_details, g.max_members, g.created_at,
            c.course_code, c.course_name, c.semester, s.name AS creator_name,
            (SELECT COUNT(*)
             FROM study_group_members m
             WHERE m.group_id = g.group_id) AS member_count,
            EXISTS(
                SELECT 1
                FROM study_group_members mine
                WHERE mine.group_id = g.group_id
                  AND mine.student_db_id = ?
            ) AS joined_by_me
     FROM study_groups g
     INNER JOIN courses c ON c.course_id = g.course_id
     INNER JOIN students s ON s.student_db_id = g.created_by_student
     WHERE (? = 0 OR g.course_id = ?)
       AND (? = "" OR g.title LIKE ? OR c.course_code LIKE ?
            OR c.course_name LIKE ?)
     ORDER BY g.created_at DESC'
);
mysqli_stmt_bind_param(
    $groupsStmt,
    'iiissss',
    $studentId,
    $courseFilter,
    $courseFilter,
    $search,
    $searchPattern,
    $searchPattern,
    $searchPattern
);
mysqli_stmt_execute($groupsStmt);
$groupsResult = mysqli_stmt_get_result($groupsStmt);

include __DIR__ . '/../includes/header.php';
?>

<main class="study-groups-page">
    <header class="study-groups-heading">
        <span class="study-groups-eyebrow">LEARN TOGETHER</span>
        <h1>Find your <span>Study Group</span></h1>
        <p>Join classmates studying the same course, or start a group of your own.</p>
    </header>

    <?php if ($flash): ?>
        <div class="study-groups-message study-groups-success" role="status">
            <?= studyGroupsEscape($flash) ?>
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="study-groups-message study-groups-error" role="alert">
            <?= studyGroupsEscape($error) ?>
        </div>
    <?php endif; ?>

    <section class="study-group-create">
        <h2>Create a study group</h2>
        <p>You'll be the first member. Share a course and how classmates can meet.</p>
        <?php if ($courses === []): ?>
            <p class="study-groups-empty-note">No courses are available yet.</p>
        <?php else: ?>
            <form method="POST" class="study-group-form">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= studyGroupsEscape($_SESSION['study_groups_csrf']) ?>"
                >
                <input type="hidden" name="action" value="create_group">
                <div class="study-group-form-grid">
                    <label>
                        Course *
                        <select name="course_id" required>
                            <option value="">Choose a course</option>
                            <?php foreach ($courses as $course): ?>
                                <?php
                                $courseLabel = $course['course_code'] . ' — '
                                    . $course['course_name'];
                                if (!empty($course['semester'])) {
                                    $courseLabel .= ' (Semester ' . $course['semester'] . ')';
                                }
                                ?>
                                <option
                                    value="<?= (int)$course['course_id'] ?>"
                                    <?= (string)$course['course_id'] === $values['course_id'] ? 'selected' : '' ?>
                                >
                                    <?= studyGroupsEscape($courseLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        Group name *
                        <input
                            name="title"
                            maxlength="150"
                            required
                            value="<?= studyGroupsEscape($values['title']) ?>"
                            placeholder="e.g. CSE 2201 weekly revision"
                        >
                    </label>
                    <label>
                        Maximum members
                        <input
                            type="number"
                            name="max_members"
                            min="2"
                            max="50"
                            required
                            value="<?= studyGroupsEscape($values['max_members']) ?>"
                        >
                    </label>
                    <label class="study-group-field-full">
                        Meeting details (optional)
                        <input
                            name="meeting_details"
                            maxlength="250"
                            value="<?= studyGroupsEscape($values['meeting_details']) ?>"
                            placeholder="e.g. Library, Sundays at 3 PM"
                        >
                    </label>
                    <label class="study-group-field-full">
                        Description (optional)
                        <textarea
                            name="description"
                            maxlength="2000"
                            rows="3"
                            placeholder="What will your group study?"
                        ><?= studyGroupsEscape($values['description']) ?></textarea>
                    </label>
                </div>
                <button class="study-group-button" type="submit">Create group</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="study-groups-list-section">
        <div class="study-groups-list-heading">
            <div>
                <h2>Available groups</h2>
                <p>Filter by course or search by course name and group title.</p>
            </div>
        </div>
        <form method="GET" class="study-groups-filter">
            <label>
                <span class="visually-hidden">Filter by course</span>
                <select name="course">
                    <option value="0">All courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option
                            value="<?= (int)$course['course_id'] ?>"
                            <?= $courseFilter === (int)$course['course_id'] ? 'selected' : '' ?>
                        >
                            <?= studyGroupsEscape($course['course_code'] . ' — ' . $course['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span class="visually-hidden">Search groups</span>
                <input
                    type="search"
                    name="q"
                    value="<?= studyGroupsEscape($search) ?>"
                    placeholder="Search groups or courses"
                >
            </label>
            <button class="study-group-button" type="submit">Search</button>
            <?php if ($courseFilter > 0 || $search !== ''): ?>
                <a class="study-groups-clear" href="study_groups.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="study-groups-list">
            <?php if (mysqli_num_rows($groupsResult) === 0): ?>
                <div class="study-groups-empty">
                    <span aria-hidden="true">👥</span>
                    <h3>No study groups found</h3>
                    <p>Try a different search or create the first group for your course.</p>
                </div>
            <?php else: ?>
                <?php while ($group = mysqli_fetch_assoc($groupsResult)): ?>
                    <?php
                    $isOwner = (int)$group['created_by_student'] === $studentId;
                    $isMember = (int)$group['joined_by_me'] === 1;
                    $memberCount = (int)$group['member_count'];
                    $isFull = $memberCount >= (int)$group['max_members'];
                    ?>
                    <article class="study-group-card">
                        <div class="study-group-card-top">
                            <span class="study-group-course">
                                <?= studyGroupsEscape($group['course_code'] . ' — ' . $group['course_name']) ?>
                                <?php if (!empty($group['semester'])): ?>
                                    · Semester <?= studyGroupsEscape($group['semester']) ?>
                                <?php endif; ?>
                            </span>
                            <span class="study-group-members">
                                <?= $memberCount ?> / <?= (int)$group['max_members'] ?> members
                            </span>
                        </div>
                        <h3><?= studyGroupsEscape($group['title']) ?></h3>
                        <p class="study-group-owner">
                            Started by <?= studyGroupsEscape($group['creator_name']) ?>
                            · <?= studyGroupsEscape(date('M d, Y', strtotime($group['created_at']))) ?>
                        </p>
                        <?php if (!empty($group['description'])): ?>
                            <div class="study-group-description">
                                <?= nl2br(studyGroupsEscape($group['description'])) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($group['meeting_details'])): ?>
                            <p class="study-group-meeting">
                                <strong>Meeting:</strong>
                                <?= studyGroupsEscape($group['meeting_details']) ?>
                            </p>
                        <?php endif; ?>
                        <div class="study-group-actions">
                            <?php if ($isOwner): ?>
                                <span class="study-group-status">You created this group</span>
                                <a
                                    class="study-group-private-link"
                                    href="study_group.php?id=<?= (int)$group['group_id'] ?>"
                                >
                                    Open private group
                                </a>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= studyGroupsEscape($_SESSION['study_groups_csrf']) ?>">
                                    <input type="hidden" name="action" value="delete_group">
                                    <input type="hidden" name="group_id" value="<?= (int)$group['group_id'] ?>">
                                    <button class="study-group-button study-group-danger" type="submit">
                                        Delete group
                                    </button>
                                </form>
                            <?php elseif ($isMember): ?>
                                <span class="study-group-status">You are a member</span>
                                <a
                                    class="study-group-private-link"
                                    href="study_group.php?id=<?= (int)$group['group_id'] ?>"
                                >
                                    Open private group
                                </a>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= studyGroupsEscape($_SESSION['study_groups_csrf']) ?>">
                                    <input type="hidden" name="action" value="leave_group">
                                    <input type="hidden" name="group_id" value="<?= (int)$group['group_id'] ?>">
                                    <button class="study-group-button study-group-secondary" type="submit">
                                        Leave group
                                    </button>
                                </form>
                            <?php elseif ($isFull): ?>
                                <span class="study-group-status">Group is full</span>
                            <?php else: ?>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= studyGroupsEscape($_SESSION['study_groups_csrf']) ?>">
                                    <input type="hidden" name="action" value="join_group">
                                    <input type="hidden" name="group_id" value="<?= (int)$group['group_id'] ?>">
                                    <button class="study-group-button" type="submit">Join group</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>
</main>

<style>
    .study-groups-page {
        width: min(950px, 92%);
        min-height: 55vh;
        margin: 45px auto 60px;
    }

    .study-groups-heading {
        margin-bottom: 25px;
        text-align: center;
    }

    .study-groups-eyebrow {
        color: #6366f1;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 1.4px;
    }

    .study-groups-heading h1 {
        margin: 9px 0;
        color: #172033;
        font-size: clamp(30px, 5vw, 42px);
    }

    .study-groups-heading h1 span {
        color: #6366f1;
    }

    .study-groups-heading p,
    .study-group-create > p,
    .study-groups-list-heading p {
        margin: 0;
        color: #64748b;
        line-height: 1.7;
    }

    .study-group-create,
    .study-group-card,
    .study-groups-empty {
        padding: 23px;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 8px 24px rgba(31, 41, 55, .05);
    }

    .study-group-create {
        margin-bottom: 32px;
    }

    .study-group-create h2,
    .study-groups-list-heading h2 {
        margin: 0 0 6px;
        color: #172554;
        font-size: 21px;
    }

    .study-group-form {
        margin-top: 20px;
    }

    .study-group-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .study-group-form-grid label,
    .study-groups-filter label {
        display: grid;
        gap: 6px;
        color: #334155;
        font-size: 13px;
        font-weight: 650;
    }

    .study-group-field-full {
        grid-column: 1 / -1;
    }

    .study-group-form input,
    .study-group-form select,
    .study-group-form textarea,
    .study-groups-filter input,
    .study-groups-filter select {
        box-sizing: border-box;
        width: 100%;
        padding: 10px 11px;
        border: 1px solid #cbd5e1;
        border-radius: 7px;
        background: #fff;
        color: #243047;
        font: inherit;
    }

    .study-group-form textarea {
        resize: vertical;
    }

    .study-group-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 15px;
        border: 0;
        border-radius: 8px;
        background: #4f46e5;
        color: #fff;
        font: inherit;
        font-weight: 650;
        text-decoration: none;
        cursor: pointer;
    }

    .study-group-button:hover {
        background: #4338ca;
    }

    .study-group-form > .study-group-button {
        margin-top: 15px;
    }

    .study-groups-message {
        padding: 12px 15px;
        margin: 0 0 18px;
        border-radius: 9px;
        line-height: 1.5;
    }

    .study-groups-success {
        background: #dcfce7;
        color: #166534;
    }

    .study-groups-error {
        background: #fee2e2;
        color: #991b1b;
    }

    .study-groups-list-heading {
        margin-bottom: 15px;
    }

    .study-groups-filter {
        display: grid;
        grid-template-columns: minmax(180px, 1fr) minmax(180px, 1fr) auto auto;
        align-items: end;
        gap: 10px;
        margin-bottom: 17px;
    }

    .study-groups-clear {
        padding: 10px 4px;
        color: #4f46e5;
        text-decoration: none;
    }

    .study-groups-list {
        display: grid;
        gap: 14px;
    }

    .study-group-card-top,
    .study-group-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .study-group-course {
        color: #4f46e5;
        font-size: 13px;
        font-weight: 700;
    }

    .study-group-members,
    .study-group-owner,
    .study-group-status {
        color: #64748b;
        font-size: 13px;
    }

    .study-group-card h3 {
        margin: 14px 0 5px;
        color: #172554;
        font-size: 20px;
    }

    .study-group-owner {
        margin: 0 0 12px;
    }

    .study-group-description,
    .study-group-meeting {
        color: #475569;
        line-height: 1.7;
    }

    .study-group-meeting {
        margin-bottom: 0;
    }

    .study-group-actions {
        justify-content: flex-start;
        margin-top: 18px;
    }

    .study-group-actions form {
        margin-left: auto;
    }

    .study-group-private-link {
        color: #4f46e5;
        font-size: 14px;
        font-weight: 650;
        text-decoration: none;
    }

    .study-group-private-link:hover {
        text-decoration: underline;
    }

    .study-group-secondary {
        background: #e2e8f0;
        color: #334155;
    }

    .study-group-secondary:hover {
        background: #cbd5e1;
    }

    .study-group-danger {
        background: #fee2e2;
        color: #991b1b;
    }

    .study-group-danger:hover {
        background: #fecaca;
    }

    .study-groups-empty {
        text-align: center;
        color: #64748b;
    }

    .study-groups-empty > span {
        font-size: 32px;
    }

    .study-groups-empty h3 {
        margin-bottom: 6px;
        color: #172554;
    }

    .study-groups-empty p,
    .study-groups-empty-note {
        margin-bottom: 0;
        color: #64748b;
        line-height: 1.6;
    }

    @media (max-width: 650px) {
        .study-group-form-grid,
        .study-groups-filter {
            grid-template-columns: 1fr;
        }

        .study-group-field-full {
            grid-column: auto;
        }

        .study-group-actions form {
            margin-left: 0;
        }
    }
</style>

<?php
mysqli_stmt_close($groupsStmt);
include __DIR__ . '/../includes/footer.php';
?>
