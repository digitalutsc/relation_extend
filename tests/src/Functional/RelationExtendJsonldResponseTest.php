<?php

namespace Drupal\Tests\relation_extend\Functional;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\relation_extend\Traits\RelationExtendTestTrait;
use Drupal\rest\Entity\RestResourceConfig;
use Drupal\rest\RestResourceConfigInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the ?_format=jsonld responses of documents and people.
 *
 * @group relation_extend
 */
#[RunTestsInSeparateProcesses]
class RelationExtendJsonldResponseTest extends BrowserTestBase {

  use RelationExtendTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'taxonomy',
    'link',
    'path_alias',
    'serialization',
    'hal',
    'rdf',
    'jsonld',
    'rest',
    'relation_extend',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpRelationModel();

    // The REST resources the site serves JSON-LD through.
    foreach (['node', 'taxonomy_term'] as $entity_type) {
      RestResourceConfig::create([
        'id' => "entity.$entity_type",
        'plugin_id' => "entity:$entity_type",
        'granularity' => RestResourceConfigInterface::RESOURCE_GRANULARITY,
        'configuration' => [
          'methods' => ['GET'],
          'formats' => ['jsonld'],
          'authentication' => ['cookie'],
        ],
      ])->save();
    }
    $this->container->get('router.builder')->rebuild();
    user_role_grant_permissions('anonymous', ['access content']);
  }

  /**
   * {@inheritdoc}
   */
  protected function jsonldBaseUrl(): string {
    return $this->baseUrl;
  }

  /**
   * A document's JSON-LD carries the typed relation instead of the raw one.
   */
  public function testDocumentResponse(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $original = $this->createDocument('Original');
    $translation = $this->createDocument('Translation');
    $relationship = $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $translation,
      'field_to_document' => $original,
    ]);
    $this->addRelationship($translation, $relationship);
    $this->addRelationship($original, $relationship);

    $item = $this->getGraphItem($translation);
    $this->assertSame([['@id' => $this->jsonldId($original)]], $item['http://schema.org/translationOfWork']);
    $this->assertArrayNotHasKey('http://purl.org/dc/terms/relation', $item);

    $item = $this->getGraphItem($original);
    $this->assertArrayNotHasKey('http://schema.org/translationOfWork', $item);
  }

  /**
   * A person's JSON-LD carries the typed relation to the document.
   */
  public function testPersonResponse(): void {
    $role = $this->createRoleTerm('Author', 'http://schema.org/author');
    $document = $this->createDocument('Letter');
    $person = $this->createPerson('Dragoman');
    $relationship = $this->createRelationship('relationship_document_to_person', [
      'field_role' => [$role],
      'field_related_document' => $document,
      'field_related_person' => $person,
    ]);
    $this->addRelationship($person, $relationship);

    $item = $this->getGraphItem($person);
    $this->assertSame([['@id' => $this->jsonldId($document)]], $item['http://schema.org/author']);
  }

  /**
   * A relationship node without its "from" entity doesn't break the response.
   */
  public function testIncompleteRelationshipResponse(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $document = $this->createDocument('Document');
    $gone = $this->createDocument('Gone');
    $this->addRelationship($document, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $gone,
      'field_to_document' => $document,
    ]));
    $gone->delete();

    $item = $this->getGraphItem($document);
    $this->assertArrayNotHasKey('http://schema.org/translationOfWork', $item);
  }

  /**
   * Fetches an entity's JSON-LD and returns its @graph item.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or term.
   *
   * @return array
   *   The graph item.
   */
  protected function getGraphItem(EntityInterface $entity): array {
    $body = $this->drupalGet($entity->toUrl(), ['query' => ['_format' => 'jsonld']]);
    $this->assertSession()->statusCodeEquals(200);
    $normalized = Json::decode($body);
    $this->assertIsArray($normalized, $body);
    foreach ($normalized['@graph'] as $item) {
      if ($item['@id'] === $this->jsonldId($entity)) {
        return $item;
      }
    }
    $this->fail('No @graph item for ' . $this->jsonldId($entity) . ' in ' . $body);
  }

}
