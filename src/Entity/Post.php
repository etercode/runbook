<?php

namespace App\Entity;

use App\Entity\Traits\TimestampableTrait;
use App\Repository\PostRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A single learning entry. A post is either *standalone* (its content lives in
 * the body) or a *guide* that groups other posts as an ordered list of steps.
 * A step is just a reference to another full post (see {@see PostStep}), so any
 * post can also be viewed on its own. Belongs to many categories.
 */
#[ORM\Entity(repositoryClass: PostRepository::class)]
#[ORM\Table(name: 'posts')]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'uniq_post_slug', columns: ['slug'], options: ['where' => '(deleted_at IS NULL)'])]
#[ORM\Index(name: 'idx_post_published', columns: ['published'])]
class Post
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $author = null;

    #[ORM\Column(length: 200)]
    private ?string $title = null;

    /**
     * URL-friendly identifier derived from the title, unique among active posts.
     */
    #[ORM\Column(length: 220)]
    private ?string $slug = null;

    /**
     * Short one/two-sentence description shown in listings. Optional.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $summary = null;

    /**
     * Main content for a standalone post, or the intro/overview for a guide.
     * Markdown. Optional (a guide may carry all its content in its steps).
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    /**
     * Drafts are hidden from public listings; only visible to authoring.
     */
    #[ORM\Column]
    private bool $published = true;

    /**
     * Whether the post appears in browse surfaces (the main feed, search, and
     * category listings). Unlisted posts are still public by direct URL and
     * still appear inside any guide that references them — this is how a step
     * created just for one guide stays out of the main feed. Default true.
     */
    #[ORM\Column(options: ['default' => true])]
    private bool $listed = true;

    /**
     * Ordered references to the child posts that make up this guide.
     *
     * @var Collection<int, PostStep>
     */
    #[ORM\OneToMany(targetEntity: PostStep::class, mappedBy: 'parent', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $steps;

    /**
     * @var Collection<int, Category>
     */
    #[ORM\ManyToMany(targetEntity: Category::class, inversedBy: 'posts')]
    #[ORM\JoinTable(name: 'post_category')]
    private Collection $categories;

    public function __construct()
    {
        $this->steps = new ArrayCollection();
        $this->categories = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function setAuthor(User $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): static
    {
        $this->published = $published;

        return $this;
    }

    public function isListed(): bool
    {
        return $this->listed;
    }

    public function setListed(bool $listed): static
    {
        $this->listed = $listed;

        return $this;
    }

    /**
     * @return Collection<int, PostStep>
     */
    public function getSteps(): Collection
    {
        return $this->steps;
    }

    public function addStep(PostStep $step): static
    {
        if (!$this->steps->contains($step)) {
            $this->steps->add($step);
            $step->setParent($this);
        }

        return $this;
    }

    public function removeStep(PostStep $step): static
    {
        // orphanRemoval deletes the link row once it leaves the collection.
        $this->steps->removeElement($step);

        return $this;
    }

    public function isGuide(): bool
    {
        return !$this->steps->isEmpty();
    }

    /**
     * @return Collection<int, Category>
     */
    public function getCategories(): Collection
    {
        return $this->categories;
    }

    public function addCategory(Category $category): static
    {
        if (!$this->categories->contains($category)) {
            $this->categories->add($category);
        }

        return $this;
    }

    public function removeCategory(Category $category): static
    {
        $this->categories->removeElement($category);

        return $this;
    }

    public function clearCategories(): static
    {
        $this->categories->clear();

        return $this;
    }
}
