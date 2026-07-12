<?php

namespace App\Entity;

use App\Repository\PostStepRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An ordered membership link: it places one post (the {@see $child}) as a step
 * inside another post (the {@see $parent}). A step is therefore just a
 * reference to a full, independently-viewable post — grouping standalone posts
 * into a guide. The same child may appear in several guides.
 */
#[ORM\Entity(repositoryClass: PostStepRepository::class)]
#[ORM\Table(name: 'post_steps')]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'uniq_post_step', columns: ['parent_id', 'child_id'])]
#[ORM\Index(name: 'idx_post_step_parent', columns: ['parent_id', 'position'])]
class PostStep
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Post::class, inversedBy: 'steps')]
    #[ORM\JoinColumn(name: 'parent_id', nullable: false, onDelete: 'CASCADE')]
    private ?Post $parent = null;

    #[ORM\ManyToOne(targetEntity: Post::class)]
    #[ORM\JoinColumn(name: 'child_id', nullable: false, onDelete: 'CASCADE')]
    private ?Post $child = null;

    /**
     * 1-based ordinal within the parent guide.
     */
    #[ORM\Column]
    private int $position = 1;

    /**
     * Optional guide-specific lead-in for this step (Markdown). Lives on the
     * link, not the child post, so the same post can carry a different note in
     * each guide that references it.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\PrePersist]
    public function initCreatedAt(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getParent(): ?Post
    {
        return $this->parent;
    }

    public function setParent(Post $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    public function getChild(): ?Post
    {
        return $this->child;
    }

    public function setChild(Post $child): static
    {
        $this->child = $child;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }
}
