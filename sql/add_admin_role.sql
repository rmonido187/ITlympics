ALTER TABLE `users`
  MODIFY `role` enum('Student','Student Council','Admin') NOT NULL DEFAULT 'Student';
