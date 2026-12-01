CREATE TABLE study_groups (
    group_id INT AUTO_INCREMENT PRIMARY KEY,
    course_id INT NOT NULL,
    created_by_student INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    meeting_details VARCHAR(250),
    max_members TINYINT UNSIGNED NOT NULL DEFAULT 6,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (course_id)
        REFERENCES courses(course_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    FOREIGN KEY (created_by_student)
        REFERENCES students(student_db_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

CREATE TABLE study_group_members (
    group_id INT NOT NULL,
    student_db_id INT NOT NULL,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, student_db_id),

    FOREIGN KEY (group_id)
        REFERENCES study_groups(group_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    FOREIGN KEY (student_db_id)
        REFERENCES students(student_db_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);
