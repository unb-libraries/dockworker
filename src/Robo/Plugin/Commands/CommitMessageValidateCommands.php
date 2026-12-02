<?php

namespace Dockworker\Robo\Plugin\Commands;

use Consolidation\AnnotatedCommand\CommandData;
use Dockworker\DockworkerCommands;
use Dockworker\Git\GitCommitMessageValidatorTrait;
use Dockworker\IO\DockworkerIOTrait;
use Dockworker\Jira\JiraConnectorTrait;
use Dockworker\Jira\JiraProjectKeysTrait;

/**
 * Defines commands used to validate a git commit message.
 *
 * @link https://github.com/acquia/blt Acquia BLT
 * @link https://github.com/mleko/validate-commit Commit Validation
 */
class CommitMessageValidateCommands extends DockworkerCommands
{
    use DockworkerIOTrait;
    use GitCommitMessageValidatorTrait;
    use JiraConnectorTrait;
    use JiraProjectKeysTrait;

    protected const ERROR_INVALID_COMMIT_MESSAGE = 'Invalid commit message!';
    protected const ERROR_MISSING_JIRA_INFO = 'Commit aborted: add a Refs footer with a JIRA issue or FogBugz case.';
    protected const WARN_MISSING_JIRA_INFO = 'The commit message has no Refs footer with a JIRA issue or FogBugz case.';
    protected const ASK_MISSING_JIRA_INFO_ACTION = 'Would you like to (c) create a new stub issue, (l) list open issues, (i) ignore the warning, or (a) abort the commit?';

    /**
     * Validates a git commit message for this application.
     *
     * @param string $message_file
     *   The path to a file containing the git commit message.
     *
     * @command git:commit:validate-message
     * @usage /tmp/commit_msg.txt
     * @hidden
     *
     * @throws \Dockworker\DockworkerException
     * @throws \Exception
     */
    public function validateCommitMsg(
        string $message_file
    ): void {
        $this->setCommitMessage(file_get_contents($message_file));
        if ($this->isGitGeneratedCommitMessage()) {
            return;
        }
        $valid_keys = array_merge(
            $this->jiraGlobalProjectKeys,
            $this->jiraProjectKeys
        );

        // Validators.
        $this->getValidateIsEmpty();
        if (empty($this->errors)) {
            $this->getValidateSubjectFormat();
            $this->getValidateSubjectLength();
            $this->getValidatePeriodEnding();
            $this->getValidateSubjectJiraKey($valid_keys);
            $this->getValidateBodySeparation();
            $this->getValidateMessageWidth();
        }
        $has_issue_reference = $this->getValidateRefsFooter($valid_keys);

        // Process universal errors.
        if (!empty($this->errors)) {
            $this->dockworkerIO->section('Commit Message Validation Failure(s):');
            $this->dockworkerIO->listing($this->errors);
            $this->showSampleCommitMessage();
            exit(1);
        }
        if (!empty($this->warnings)) {
            $this->dockworkerIO->warning($this->warnings);
        }

        if (!empty($valid_keys) && !$has_issue_reference) {
            $this->handleMissingJiraReference();
        }
    }

    /**
     * Validates arguments for validate:git:commit-msg.
     *
     * @hook validate git:commit:validate-message
     *
     * @throws \Dockworker\DockworkerException
     */
    public function validateCommitMsgValidator(CommandData $commandData): void
    {
        // Validates the commit message's filepath.
        $message_file = $commandData->input()->getArgument('message_file');
        $this->exceptIfFileDoesNotExist($message_file);
    }

    /**
     * Asks the user how to proceed when the message references no issue.
     *
     * Without a terminal to ask on, the commit proceeds with the warning.
     *
     * @throws \Exception
     */
    protected function handleMissingJiraReference(): void
    {
        $this->dockworkerIO->warning(self::WARN_MISSING_JIRA_INFO);
        $this->showSampleCommitMessage();
        if (!stream_isatty(STDIN)) {
            return;
        }
        $action = $this->dockworkerIO->ask(self::ASK_MISSING_JIRA_INFO_ACTION, 'c');
        switch ($action) {
            case 'i':
                break;
            case 'l':
                $this->dockworkerIO->writeln('Listing open issues in Jira...');
                $this->displayOpenJiraIssues();
                exit(1);
            case 'c':
                $this->dockworkerIO->writeln('Creating stub issue in Jira...');
                $this->createNewJiraStubIssue();
                exit(1);
            default:
                $this->dockworkerIO->error(self::ERROR_MISSING_JIRA_INFO);
                exit(1);
        }
    }
}
