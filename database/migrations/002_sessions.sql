CREATE TABLE active_sessions(token CHAR(64) PRIMARY KEY,user_id INT NOT NULL,version INT NOT NULL,seen DATETIME NOT NULL,INDEX(user_id,seen),FOREIGN KEY(user_id) REFERENCES users(id));
