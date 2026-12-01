<?php

namespace Drupal\Tests\relation_extend\Kernel;

use Drupal\Core\Entity\EntityInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\relation_extend\Traits\RelationExtendTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Base class for the JSON-LD kernel tests of relation_extend.
 */
abstract class RelationExtendKernelTestBase extends KernelTestBase {

  use NodeCreationTrait;
  use RelationExtendTestTrait;
  use UserCreationTrait;

  /**
   * The dcterms:relation predicate as JSON-LD writes it without @context.
   */
  const RELATION = 'http://purl.org/dc/terms/relation';

  /**
   * The base URL of the test request.
   */
  const BASE = 'http://localhost';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'link',
    'node',
    'taxonomy',
    'path_alias',
    'serialization',
    'hal',
    'rdf',
    'jsonld',
    'relation_extend',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'field', 'filter', 'node', 'hal', 'jsonld']);

    $this->setUpRelationModel();

    $this->setUpCurrentUser([], ['access content']);
  }

  /**
   * Normalizes an entity to JSON-LD and fails on any PHP warning.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   *
   * @return array
   *   The normalized JSON-LD array.
   */
  protected function normalize(EntityInterface $entity): array {
    // Load a fresh copy, as the REST resource does.
    $entity = $this->container->get('entity_type.manager')
      ->getStorage($entity->getEntityTypeId())
      ->loadUnchanged($entity->id());
    $errors = [];
    set_error_handler(function ($severity, $message, $file, $line) use (&$errors) {
      $errors[] = "$message in $file:$line";
      return TRUE;
    }, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE);
    try {
      $normalized = $this->container->get('serializer')->normalize($entity, 'jsonld');
    }
    finally {
      restore_error_handler();
    }
    $this->assertSame([], $errors, "PHP warnings while normalizing:\n" . implode("\n", $errors));
    return $normalized;
  }

  /**
   * Returns the @graph item of an entity in a normalized array.
   *
   * @param array $normalized
   *   The normalized JSON-LD array.
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity.
   *
   * @return array
   *   The graph item.
   */
  protected function graphItem(array $normalized, EntityInterface $entity): array {
    $id = $this->container->get('jsonld.normalizer_utils')->getEntityUri($entity);
    foreach ($normalized['@graph'] as $item) {
      if (($item['@id'] ?? NULL) === $id) {
        return $item;
      }
    }
    $this->fail("No @graph item for $id.");
  }

  /**
   * {@inheritdoc}
   */
  protected function jsonldBaseUrl(): string {
    return static::BASE;
  }

  /**
   * Returns the typed predicates added to a graph item.
   *
   * @param array $item
   *   A graph item.
   *
   * @return array
   *   The @id values keyed by predicate, without the predicates JSON-LD
   *   writes itself (@id, @type, dcterms:title, schema:name).
   */
  protected function typedRelations(array $item): array {
    unset($item['@id'], $item['@type'], $item['http://purl.org/dc/terms/title'], $item['http://schema.org/name'], $item[static::RELATION]);
    $relations = [];
    foreach ($item as $predicate => $values) {
      $relations[$predicate] = array_column($values, '@id');
    }
    ksort($relations);
    return $relations;
  }

}
