<?php

namespace Dockworker\Git;

use Dockworker\IO\DockworkerIOTrait;

/**
 * Provides methods to validate git commit messages based on standards.
 *
 * @link https://docs.lib.unb.ca/how-to/team/write-an-effective-git-commit-message/
 */
trait GitCommitMessageValidatorTrait
{
    use DockworkerIOTrait;

    /**
     * The commit types the standard accepts.
     *
     * @var string[]
     */
    private array $commitTypes = [
        'docs',
        'feat',
        'fix',
        'ops',
        'refactor',
        'test',
    ];

    /**
     * Any errors thrown during the validation.
     *
     * @var string[]
     */
    private array $errors = [];

    /**
     * The maximum length of a line in the commit message body.
     *
     * @var int
     */
    private int $maxBodyLineLength = 72;

    /**
     * The maximum length of the commit message subject line.
     *
     * @var int
     */
    private int $maxSubjectLength = 80;

    /**
     * The entire git commit message, with git's comment lines removed.
     *
     * @var string
     */
    private string $message;

    /**
     * The sample valid commit message.
     *
     * @var string[]
     */
    private array $sampleCommitMessage = [
        'Example Valid Commit Message:',
        'feat(ui/admin): add fonds date picker',
        'Refs: HERB-135',
        'Standard: https://docs.lib.unb.ca/how-to/team/write-an-effective-git-commit-message/',
    ];

    /**
     * The subject line of the git commit message.
     *
     * @var string
     */
    private string $subjectLine;

    /**
     * The length of the subject line the standard asks authors to aim for.
     *
     * @var int
     */
    private int $targetSubjectLength = 72;

    /**
     * Any non-blocking warnings raised during the validation.
     *
     * @var string[]
     */
    private array $warnings = [];

    /**
     * Validates the commit message against a body separator constraint.
     */
    public function getValidateBodySeparation(): void
    {
        $lines = explode("\n", $this->message);
        if (count($lines) < 2) {
            return;
        }
        if ('' !== trim($lines[1])) {
            $this->errors[] = 'Subject line is not separated from body with a blank line';
        }
    }

    /**
     * Validates the commit message body against a maximum width constraint.
     *
     * Lines holding a URL are exempt, since a URL cannot be wrapped.
     */
    public function getValidateMessageWidth(): void
    {
        $body_lines = array_slice(explode("\n", $this->message), 1);
        foreach ($body_lines as $line) {
            $length = mb_strlen($line);
            if ($length > $this->maxBodyLineLength && !str_contains($line, '://')) {
                $this->errors[] = sprintf(
                    'Body line length (%d) exceeds %d characters',
                    $length,
                    $this->maxBodyLineLength
                );
                return;
            }
        }
    }

    /**
     * Determines if git wrote the commit message.
     *
     * The standard keeps the message git generates for merges and reverts.
     *
     * @return bool
     *   True if the message is a merge or revert message. False otherwise.
     */
    protected function isGitGeneratedCommitMessage(): bool
    {
        return (bool) preg_match('/^(Merge|Revert) /', $this->subjectLine);
    }

    /**
     * Sets the commit message to validate from the contents of git's file.
     *
     * Removes git's comment lines and everything below the scissors line
     * that 'git commit --verbose' adds.
     *
     * @param string $raw_message
     *   The contents of the commit message file.
     */
    protected function setCommitMessage(string $raw_message): void
    {
        $lines = [];
        foreach (preg_split('/\R/', $raw_message) as $line) {
            if (preg_match('/^# -+ >8 -+$/', $line)) {
                break;
            }
            if (!str_starts_with($line, '#')) {
                $lines[] = rtrim($line);
            }
        }
        $this->message = trim(implode("\n", $lines), "\n");
        $this->subjectLine = explode("\n", $this->message)[0];
    }

    /**
     * Displays a sample valid commit message.
     */
    protected function showSampleCommitMessage(): void
    {
        $this->dockworkerIO->note(
            $this->sampleCommitMessage
        );
    }

    /**
     * Validates if the commit message is empty.
     */
    private function getValidateIsEmpty(): void
    {
        if (trim($this->subjectLine) == '') {
            $this->errors[] = 'Subject line is empty';
        }
    }

    /**
     * Validates if the commit message subject ends in a full stop.
     */
    private function getValidatePeriodEnding(): void
    {
        if (str_ends_with($this->subjectLine, '.')) {
            $this->errors[] = 'Subject line ends with a period';
        }
    }

    /**
     * Validates the Refs footers and looks for a reference to an issue.
     *
     * A footer accepts Jira issue keys ('KEY-123') and FogBugz cases
     * ('BugzID: 123'), the text the FogBugz GitHub webhook matches.
     *
     * @param string[] $project_keys
     *   An array of Jira project keys acceptable for this message.
     *
     * @return bool
     *   True if a Refs footer holds a FogBugz case or an issue from one of
     *   the project keys. False otherwise.
     */
    private function getValidateRefsFooter(array $project_keys): bool
    {
        $has_reference = false;
        $reference = '(?:[A-Z][A-Z0-9]*-[0-9]+|BugzID: [0-9]+)';
        $body_lines = array_slice(explode("\n", $this->message), 1);
        foreach ($body_lines as $line) {
            if (!preg_match('/^refs\b/i', $line)) {
                continue;
            }
            if (!preg_match("/^Refs: ($reference(?:, $reference)*)$/", $line, $matches)) {
                $this->errors[] = sprintf(
                    "Footer '%s' is malformed. Write 'Refs: KEY-123' or 'Refs: BugzID: 123', "
                    . "with several references separated by ', '",
                    $line
                );
                continue;
            }
            foreach (explode(', ', $matches[1]) as $issue) {
                if (
                    str_starts_with($issue, 'BugzID: ')
                    || in_array(strstr($issue, '-', true), $project_keys, true)
                ) {
                    $has_reference = true;
                }
            }
        }
        return $has_reference;
    }

    /**
     * Validates the subject against the Conventional Commits format.
     */
    private function getValidateSubjectFormat(): void
    {
        $types = implode('|', $this->commitTypes);
        $pattern = "/^($types)(?:\(([^()\s]+)\))?!?: (\S.*)$/u";
        if (!preg_match($pattern, $this->subjectLine, $matches)) {
            $this->errors[] = sprintf(
                "Subject line must read '<type>(<optional scope>): <description>', with a type of %s",
                implode(', ', $this->commitTypes)
            );
            return;
        }
        // Dependency updates open with the dependency, which may be capitalized.
        if ($matches[2] !== 'deps' && preg_match('/^\p{Lu}/u', $matches[3])) {
            $this->errors[] = 'Description starts with a capital letter';
        }
    }

    /**
     * Validates that the subject line is free of issue references.
     *
     * @param string[] $project_keys
     *   An array of Jira project keys that apply to this application.
     */
    private function getValidateSubjectJiraKey(array $project_keys): void
    {
        if (preg_match('/\bBugzID\b/i', $this->subjectLine)) {
            $this->errors[] = "Subject line holds a FogBugz case. Move it to a 'Refs: BugzID: 123' footer";
        }
        if (empty($project_keys)) {
            return;
        }
        $keys = implode('|', array_map('preg_quote', $project_keys));
        if (preg_match("/\b($keys)-[0-9]+\b/i", $this->subjectLine, $matches)) {
            $this->errors[] = sprintf(
                "Subject line holds the Jira issue %s. Move it to a 'Refs: %s' footer",
                $matches[0],
                strtoupper($matches[0])
            );
        }
    }

    /**
     * Validates the commit message subject against string length constraints.
     */
    private function getValidateSubjectLength(): void
    {
        $length = mb_strlen($this->subjectLine);
        if ($length > $this->maxSubjectLength) {
            $this->errors[] = sprintf(
                'Subject line length (%d) exceeds %d characters',
                $length,
                $this->maxSubjectLength
            );
        } elseif ($length > $this->targetSubjectLength) {
            $this->warnings[] = sprintf(
                'Subject line length (%d) is above the %d character target',
                $length,
                $this->targetSubjectLength
            );
        }
    }
}
