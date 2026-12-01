<?php

namespace Drupal\Tests\relation_extend\Traits;

use Drupal\Core\Entity\EntityInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;

/**
 * Sets up the drrp-dragomans relationship model for JSON-LD tests.
 *
 * Mirrors the production configuration: documents (nodes) and people
 * (taxonomy terms) point to relationship nodes through field_relationship,
 * mapped to dcterms:relation. A relationship node has field_role (role terms
 * with field_external_uri) and either field_from_* / field_to_* or
 * field_related_* reference fields.
 */
trait RelationExtendTestTrait {

  /**
   * Returns the scheme and host the site serves JSON-LD from.
   *
   * @return string
   *   The base URL, without a trailing slash.
   */
  abstract protected function jsonldBaseUrl(): string;

  /**
   * Creates the vocabularies, content types, fields and RDF mappings.
   */
  protected function setUpRelationModel(): void {
    // The namespaces the production site configures for JSON-LD.
    \Drupal::configFactory()->getEditable('jsonld.settings')->set('rdf_namespaces', [
      ['prefix' => 'dcterms', 'namespace' => 'http://purl.org/dc/terms/'],
      ['prefix' => 'schema', 'namespace' => 'http://schema.org/'],
    ])->save();

    // Vocabularies: people and relationship roles.
    Vocabulary::create(['vid' => 'person', 'name' => 'Person'])->save();
    Vocabulary::create(['vid' => 'r', 'name' => 'Role'])->save();
    $this->createField('taxonomy_term', 'r', 'field_external_uri', 'link');

    // Content types.
    foreach (['document', 'page', 'relationship_doc_to_doc',
      'relationship_document_to_person', 'relationship_person_to_person',
    ] as $type) {
      NodeType::create(['type' => $type, 'name' => $type])->save();
    }

    // Documents and people point to relationship nodes.
    $this->createField('node', 'document', 'field_relationship', 'entity_reference', 'node', -1);
    $this->createField('taxonomy_term', 'person', 'field_relationship', 'entity_reference', 'node', -1);
    rdf_get_mapping('node', 'document')
      ->setBundleMapping(['types' => ['schema:CreativeWork']])
      ->setFieldMapping('title', ['properties' => ['dcterms:title']])
      ->setFieldMapping('field_relationship', ['properties' => ['dcterms:relation']])
      ->save();
    rdf_get_mapping('taxonomy_term', 'person')
      ->setBundleMapping(['types' => ['schema:Person']])
      ->setFieldMapping('name', ['properties' => ['schema:name']])
      ->setFieldMapping('field_relationship', ['properties' => ['dcterms:relation']])
      ->save();
    rdf_get_mapping('node', 'page')
      ->setBundleMapping(['types' => ['schema:WebPage']])
      ->setFieldMapping('title', ['properties' => ['dcterms:title']])
      ->save();

    // Relationship node types, as on drrp-dragomans.
    $this->createField('node', 'relationship_doc_to_doc', 'field_role', 'entity_reference', 'taxonomy_term', -1);
    $this->createField('node', 'relationship_doc_to_doc', 'field_from_document', 'entity_reference', 'node');
    $this->createField('node', 'relationship_doc_to_doc', 'field_to_document', 'entity_reference', 'node');
    $this->createField('node', 'relationship_document_to_person', 'field_role', 'entity_reference', 'taxonomy_term', -1);
    $this->createField('node', 'relationship_document_to_person', 'field_related_document', 'entity_reference', 'node');
    $this->createField('node', 'relationship_document_to_person', 'field_related_person', 'entity_reference', 'taxonomy_term');
    $this->createField('node', 'relationship_person_to_person', 'field_role', 'entity_reference', 'taxonomy_term', -1);
    $this->createField('node', 'relationship_person_to_person', 'field_from_person', 'entity_reference', 'taxonomy_term');
    $this->createField('node', 'relationship_person_to_person', 'field_to_person', 'entity_reference', 'taxonomy_term');
  }

  /**
   * Adds a field to a bundle, creating its storage when needed.
   *
   * @param string $entity_type
   *   The entity type ID.
   * @param string $bundle
   *   The bundle.
   * @param string $field_name
   *   The field name.
   * @param string $type
   *   The field type.
   * @param string|null $target_type
   *   The target entity type of an entity reference field.
   * @param int $cardinality
   *   The cardinality.
   */
  protected function createField(string $entity_type, string $bundle, string $field_name, string $type, ?string $target_type = NULL, int $cardinality = 1): void {
    if (!FieldStorageConfig::loadByName($entity_type, $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => $entity_type,
        'type' => $type,
        'cardinality' => $cardinality,
        'settings' => $target_type ? ['target_type' => $target_type] : [],
      ])->save();
    }
    FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => $entity_type,
      'bundle' => $bundle,
    ])->save();
  }

  /**
   * Creates a document node.
   *
   * @param string $title
   *   The title.
   * @param \Drupal\node\NodeInterface[] $relationships
   *   Relationship nodes for field_relationship.
   *
   * @return \Drupal\node\NodeInterface
   *   The document.
   */
  protected function createDocument(string $title, array $relationships = []): NodeInterface {
    return $this->createNode([
      'type' => 'document',
      'title' => $title,
      'field_relationship' => $relationships,
    ]);
  }

  /**
   * Creates a person term.
   *
   * @param string $name
   *   The name.
   * @param \Drupal\node\NodeInterface[] $relationships
   *   Relationship nodes for field_relationship.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The person.
   */
  protected function createPerson(string $name, array $relationships = []): TermInterface {
    $term = Term::create([
      'vid' => 'person',
      'name' => $name,
      'field_relationship' => $relationships,
    ]);
    $term->save();
    return $term;
  }

  /**
   * Creates a role term.
   *
   * @param string $name
   *   The name.
   * @param string|null $uri
   *   The RDF property URI in field_external_uri, if any.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The role.
   */
  protected function createRoleTerm(string $name, ?string $uri = NULL): TermInterface {
    $term = Term::create([
      'vid' => 'r',
      'name' => $name,
      'field_external_uri' => $uri ? ['uri' => $uri, 'title' => $name] : [],
    ]);
    $term->save();
    return $term;
  }

  /**
   * Creates a relationship node.
   *
   * @param string $type
   *   The relationship node type.
   * @param array $values
   *   Field values (field_role, field_from_*, field_to_*, ...).
   *
   * @return \Drupal\node\NodeInterface
   *   The relationship node.
   */
  protected function createRelationship(string $type, array $values): NodeInterface {
    return $this->createNode(['type' => $type, 'title' => $type] + $values);
  }

  /**
   * Adds a relationship node to the field_relationship of an entity.
   *
   * Corresponding Entity References does this on the site for both ends.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The document or person.
   * @param \Drupal\node\NodeInterface $relationship
   *   The relationship node.
   */
  protected function addRelationship(EntityInterface $entity, NodeInterface $relationship): void {
    $entity->get('field_relationship')->appendItem($relationship);
    $entity->save();
  }

  /**
   * Returns the URL relation_extend writes for a node or term.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The node or term.
   *
   * @return string
   *   The unaliased JSON-LD URL.
   */
  protected function jsonldId(EntityInterface $entity): string {
    $path = $entity->getEntityTypeId() === 'node' ? '/node/' : '/taxonomy/term/';
    return $this->jsonldBaseUrl() . $path . $entity->id() . '?_format=jsonld';
  }

}
