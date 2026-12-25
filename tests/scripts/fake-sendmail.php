<?php

// Stands in for the server's mail program: keeps the message and its options in a file. Used by HostMailTest.
file_put_contents((string) getenv('TEST_MAIL_FILE'), implode(' ', array_slice($argv, 1))."\n".stream_get_contents(STDIN));
exit((int) getenv('TEST_MAIL_EXIT'));
