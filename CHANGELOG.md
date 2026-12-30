CHANGELOG
=========

0.7.4
-----

* only share a Context between the Statements that have the same one: the activities, extensions,
  instructor and team of the next Statements of a registration were lost
  (new `xapi_context.fingerprint` column: update the schema of your database)
* accept a SubStatement whose Verb is already stored, and a new Verb used several times in a batch
* only load the first matching Activity or Context when a Statement is stored

0.7.3
-----

* store the content of the attachments in a binary column (`xapi_attachment.content`):
  update the schema of your database
* accept a Verb without `display` (`xapi_verb.display` is nullable): update the schema
  of your database
* only keep language tags in the display of the Verbs

0.7.2
-----

* add the registration to the key of the States: the same `stateId` can be stored
  for several registrations, and is updated or removed for one registration only
* a State stored without registration no longer replaces the State of a registration

0.7.1
-----

* fix State removal when a `stateId` is given
* do not cascade State removal to the agent
* compare all inverse functional identifiers when looking up an agent

0.7
-----

* add ORM storage for xAPI Profile documents
* exclude voided Statements from Statement list queries while preserving
  recursive StatementRef matching
* persist State update timestamps and filter State queries by `since`
* persist the Content-Type of State documents

0.6
-----

* include recursively referencing statements in non-time filtered queries
* add an index for StatementRef lookups
* filter by `stored` instead of `created`
* add indexes for stored-time ordering and statement actor, activity, and
  inverse-functional identifier filters
* add ORM repository for canonical Verb lookups

0.5
-----

* dropped doctrine QuoteStrategy service and fix columns names
* minimal Symfony packages version bumped to 7.4

0.4
-----

* dropped support for PHP < 8.4
* added unit and functional `StateRepositoryTest`

0.3
-----

* dropped support for `doctrine/orm` < 3.0

0.2
-----

* dropped support for PHP < 8.1
* add QuoteStrategy service
* Replace "json_array" by "json" into metadata 
* All dependencies from php-xapi/* are now loaded from forks at `https://github.com/evolution-job/`

0.1.0
-----

First release providing common functions for Doctrine ORM based xAPI learning
record store backends.
