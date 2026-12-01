<?php

namespace Drupal\Tests\relation_extend\Kernel;

use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the typed relations relation_extend adds to JSON-LD.
 *
 * @group relation_extend
 */
#[RunTestsInSeparateProcesses]
class RelationExtendJsonldTest extends RelationExtendKernelTestBase {

  /**
   * A document-to-document relation becomes a triple on the "from" document.
   */
  public function testDocumentToDocumentRelation(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $original = $this->createDocument('Original');
    $translation = $this->createDocument('Translation');
    $relationship = $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $translation,
      'field_to_document' => $original,
    ]);
    // Both ends point to the relationship node, as CER keeps it on the site.
    $this->addRelationship($translation, $relationship);
    $this->addRelationship($original, $relationship);

    $item = $this->graphItem($this->normalize($translation), $translation);
    $this->assertSame([
      'http://schema.org/translationOfWork' => [$this->jsonldId($original)],
    ], $this->typedRelations($item));
    $this->assertArrayNotHasKey(static::RELATION, $item, 'The expanded dcterms:relation is removed.');

    // The "to" end gets no triple; its raw relation is removed as well.
    $item = $this->graphItem($this->normalize($original), $original);
    $this->assertSame([], $this->typedRelations($item));
    $this->assertArrayNotHasKey(static::RELATION, $item);
  }

  /**
   * A role without field_external_uri uses the role term's own URL.
   */
  public function testRoleWithoutExternalUri(): void {
    $role = $this->createRoleTerm('Copy of');
    $copy = $this->createDocument('Copy');
    $source = $this->createDocument('Source');
    $this->addRelationship($copy, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $copy,
      'field_to_document' => $source,
    ]));

    $item = $this->graphItem($this->normalize($copy), $copy);
    $this->assertSame([
      static::BASE . '/taxonomy/term/' . $role->id() => [$this->jsonldId($source)],
    ], $this->typedRelations($item));
  }

  /**
   * Each role and each relation adds its own triple.
   */
  public function testMultipleRolesAndRelations(): void {
    $translation_of = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $based_on = $this->createRoleTerm('Based on', 'http://schema.org/isBasedOn');
    $cites = $this->createRoleTerm('Cites', 'http://purl.org/spar/cito/cites');
    $document = $this->createDocument('Document');
    $first = $this->createDocument('First');
    $second = $this->createDocument('Second');
    $this->addRelationship($document, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$translation_of, $based_on],
      'field_from_document' => $document,
      'field_to_document' => $first,
    ]));
    $this->addRelationship($document, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$cites, $based_on],
      'field_from_document' => $document,
      'field_to_document' => $second,
    ]));

    $item = $this->graphItem($this->normalize($document), $document);
    $this->assertSame([
      'http://purl.org/spar/cito/cites' => [$this->jsonldId($second)],
      'http://schema.org/isBasedOn' => [
        $this->jsonldId($first),
        $this->jsonldId($second),
      ],
      'http://schema.org/translationOfWork' => [$this->jsonldId($first)],
    ], $this->typedRelations($item));
    $this->assertArrayNotHasKey(static::RELATION, $item);
  }

  /**
   * A document-to-person relation adds a triple on both ends.
   */
  public function testDocumentToPersonRelation(): void {
    $role = $this->createRoleTerm('Author', 'http://schema.org/author');
    $document = $this->createDocument('Letter');
    $person = $this->createPerson('Dragoman');
    $relationship = $this->createRelationship('relationship_document_to_person', [
      'field_role' => [$role],
      'field_related_document' => $document,
      'field_related_person' => $person,
    ]);
    $this->addRelationship($document, $relationship);
    $this->addRelationship($person, $relationship);

    $item = $this->graphItem($this->normalize($document), $document);
    $this->assertSame([
      'http://schema.org/author' => [$this->jsonldId($person)],
    ], $this->typedRelations($item));
    $this->assertArrayNotHasKey(static::RELATION, $item);

    // Taxonomy terms are expanded too.
    $item = $this->graphItem($this->normalize($person), $person);
    $this->assertSame([
      'http://schema.org/author' => [$this->jsonldId($document)],
    ], $this->typedRelations($item));
    $this->assertArrayNotHasKey(static::RELATION, $item);
  }

  /**
   * A person-to-person relation adds a triple on the "from" person only.
   */
  public function testPersonToPersonRelation(): void {
    $role = $this->createRoleTerm('Parent of', 'http://schema.org/children');
    $parent = $this->createPerson('Parent');
    $child = $this->createPerson('Child');
    $relationship = $this->createRelationship('relationship_person_to_person', [
      'field_role' => [$role],
      'field_from_person' => $parent,
      'field_to_person' => $child,
    ]);
    $this->addRelationship($parent, $relationship);
    $this->addRelationship($child, $relationship);

    $item = $this->graphItem($this->normalize($parent), $parent);
    $this->assertSame([
      'http://schema.org/children' => [$this->jsonldId($child)],
    ], $this->typedRelations($item));

    $item = $this->graphItem($this->normalize($child), $child);
    $this->assertSame([], $this->typedRelations($item));
  }

  /**
   * A document with a URL alias is still found in the graph.
   */
  public function testAliasedDocument(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $original = $this->createDocument('Original');
    $translation = $this->createDocument('Translation');
    $this->addRelationship($translation, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $translation,
      'field_to_document' => $original,
    ]));
    $this->container->get('entity_type.manager')->getStorage('path_alias')->create([
      'path' => '/node/' . $translation->id(),
      'alias' => '/documents/translation',
    ])->save();
    $this->assertSame(static::BASE . '/documents/translation', $translation->toUrl('canonical', ['absolute' => TRUE])->toString());

    $item = $this->graphItem($this->normalize($translation), $translation);
    $this->assertSame([
      'http://schema.org/translationOfWork' => [$this->jsonldId($original)],
    ], $this->typedRelations($item));
  }

  /**
   * A relationship node without a role adds nothing and doesn't fail.
   */
  public function testRelationshipWithoutRole(): void {
    $document = $this->createDocument('Document');
    $other = $this->createDocument('Other');
    $this->addRelationship($document, $this->createRelationship('relationship_doc_to_doc', [
      'field_from_document' => $document,
      'field_to_document' => $other,
    ]));

    $item = $this->graphItem($this->normalize($document), $document);
    $this->assertSame([], $this->typedRelations($item));
  }

  /**
   * A relationship node with an empty "from" field doesn't break JSON-LD.
   */
  public function testEmptyFromField(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $document = $this->createDocument('Document');
    $relationship = $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_to_document' => $document,
    ]);
    $this->addRelationship($document, $relationship);

    $item = $this->graphItem($this->normalize($document), $document);
    $this->assertSame([], $this->typedRelations($item));
    $this->assertArrayNotHasKey(static::RELATION, $item);

    // The same for a person-to-person relationship.
    $person = $this->createPerson('Person');
    $this->addRelationship($person, $this->createRelationship('relationship_person_to_person', [
      'field_role' => [$role],
      'field_to_person' => $person,
    ]));
    $item = $this->graphItem($this->normalize($person), $person);
    $this->assertSame([], $this->typedRelations($item));
  }

  /**
   * Deleted documents, people and relationship nodes are skipped.
   */
  public function testDeletedReferences(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');

    // The "from" document is gone: the "to" document still serializes.
    $gone = $this->createDocument('Gone');
    $original = $this->createDocument('Original');
    $relationship = $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $gone,
      'field_to_document' => $original,
    ]);
    $this->addRelationship($original, $relationship);
    $gone->delete();
    $item = $this->graphItem($this->normalize($original), $original);
    $this->assertSame([], $this->typedRelations($item));

    // The "to" document is gone: no triple points to it.
    $translation = $this->createDocument('Translation');
    $missing = $this->createDocument('Missing');
    $this->addRelationship($translation, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $translation,
      'field_to_document' => $missing,
    ]));
    $missing->delete();
    $item = $this->graphItem($this->normalize($translation), $translation);
    $this->assertSame([], $this->typedRelations($item));

    // The related person is gone.
    $letter = $this->createDocument('Letter');
    $person = $this->createPerson('Person');
    $this->addRelationship($letter, $this->createRelationship('relationship_document_to_person', [
      'field_role' => [$role],
      'field_related_document' => $letter,
      'field_related_person' => $person,
    ]));
    $person->delete();
    $item = $this->graphItem($this->normalize($letter), $letter);
    $this->assertSame([], $this->typedRelations($item));

    // The relationship node itself is gone.
    $document = $this->createDocument('Document');
    $other = $this->createDocument('Other');
    $relationship = $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $document,
      'field_to_document' => $other,
    ]);
    $this->addRelationship($document, $relationship);
    $relationship->delete();
    $item = $this->graphItem($this->normalize($document), $document);
    $this->assertSame([], $this->typedRelations($item));

    // The role term is gone.
    $deleted_role = $this->createRoleTerm('Deleted role', 'http://example.org/deleted');
    $this->addRelationship($document, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$deleted_role],
      'field_from_document' => $document,
      'field_to_document' => $other,
    ]));
    $deleted_role->delete();
    $item = $this->graphItem($this->normalize($document), $document);
    $this->assertSame([], $this->typedRelations($item));
  }

  /**
   * A reference to anything but a node or term adds no triple.
   */
  public function testOtherTargetEntityType(): void {
    $this->createField('node', 'relationship_doc_to_doc', 'field_contributor', 'entity_reference', 'user');
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $original = $this->createDocument('Original');
    $translation = $this->createDocument('Translation');
    $contributor = $this->createUser();
    $this->addRelationship($translation, $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_contributor' => $contributor,
      'field_from_document' => $translation,
      'field_to_document' => $original,
    ]));

    $item = $this->graphItem($this->normalize($translation), $translation);
    $this->assertSame([
      'http://schema.org/translationOfWork' => [$this->jsonldId($original)],
    ], $this->typedRelations($item));
  }

  /**
   * Entities without relations serialize exactly as without the module.
   */
  public function testOtherEntitiesUnaffected(): void {
    $role = $this->createRoleTerm('Translation of', 'http://schema.org/translationOfWork');
    $page = $this->createNode(['type' => 'page', 'title' => 'About']);
    $document = $this->createDocument('Unrelated');
    $person = $this->createPerson('Nobody');
    $original = $this->createDocument('Original');
    $translation = $this->createDocument('Translation');
    $relationship = $this->createRelationship('relationship_doc_to_doc', [
      'field_role' => [$role],
      'field_from_document' => $translation,
      'field_to_document' => $original,
    ]);
    $this->addRelationship($translation, $relationship);
    $user = User::load($this->createUser()->id());

    $entities = [$page, $document, $person, $relationship, $role, $user];
    $with_module = array_map([$this, 'normalize'], $entities);

    $this->container->get('module_installer')->uninstall(['relation_extend']);
    $this->container = \Drupal::getContainer();
    $without_module = array_map([$this, 'normalize'], $entities);

    $this->assertSame($without_module, $with_module);
    // The document without relations has no dcterms:relation at all.
    $this->assertArrayNotHasKey(static::RELATION, $this->graphItem($with_module[1], $document));
  }

}
