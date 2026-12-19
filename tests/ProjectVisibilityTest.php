<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Project;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Project::canSee: who reads what is posted in a project. pages/project.php, the posts and
 * comments sent by the JSON and HTML endpoints, getcode.php and the quotes all decide with it.
 */
final class ProjectVisibilityTest extends TestCase
{
    private const int OWNER = 1;
    private const int MEMBER = 2;
    private const int STRANGER = 3;
    private const int GUEST = 0;

    public static function cases(): array
    {
        return [
            // visible, private, viewer, can see
            'public project, guest' => [true, false, self::GUEST, true],
            'public project, stranger' => [true, false, self::STRANGER, true],
            'private project (login required), guest' => [true, true, self::GUEST, false],
            'private project, stranger' => [true, true, self::STRANGER, true],
            'invisible project, guest' => [false, false, self::GUEST, false],
            'invisible project, stranger' => [false, false, self::STRANGER, false],
            'invisible project, member' => [false, false, self::MEMBER, true],
            'invisible project, owner' => [false, false, self::OWNER, true],
            'invisible and private, stranger' => [false, true, self::STRANGER, false],
            'invisible and private, member' => [false, true, self::MEMBER, true],
            'invisible and private, guest' => [false, true, self::GUEST, false],
        ];
    }

    #[DataProvider('cases')]
    public function testCanSee(bool $visible, bool $private, int $viewer, bool $expected): void
    {
        $this->assertSame($expected, Project::canSee($visible, $private, $viewer, self::OWNER, [self::MEMBER]));
    }

    public function testMembersAsTheDatabaseGivesThem(): void
    {
        // PDO may give the ids as strings
        $this->assertTrue(Project::canSee(false, false, self::MEMBER, self::OWNER, [(string) self::MEMBER]));
        $this->assertFalse(Project::canSee(false, false, self::STRANGER, self::OWNER, [(string) self::MEMBER]));
    }

    public function testAGuestIsNeverTheOwnerOfAProjectWithoutOne(): void
    {
        // getOwner() answers 0 for a project without an owner
        $this->assertFalse(Project::canSee(false, false, self::GUEST, 0, []));
    }
}
