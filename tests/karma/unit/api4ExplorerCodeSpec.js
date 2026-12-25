'use strict';

describe('api4ExplorerCode', function() {
  let codeGen;

  const schema = [
    {name: 'Contact', class: 'Civi\\Api4\\Contact', class_args: [], actions: []},
    {name: 'Email', class: 'Civi\\Api4\\Email', class_args: [], actions: []}
  ];

  beforeEach(module('api4Explorer'));

  beforeEach(inject(function(_api4ExplorerCode_) {
    codeGen = _api4ExplorerCode_;
  }));

  function generate(overrides) {
    return codeGen.writeCode(Object.assign({
      entity: 'Contact',
      action: 'get',
      params: {},
      index: undefined,
      format: 'cli',
      schema
    }, overrides));
  }

  describe('cli short syntax', function() {
    it('formats select, where, orderBy, limit/offset and boolean params', function() {
      const code = generate({
        params: {
          select: ['id', 'display_name'],
          where: [['display_name', 'LIKE', '%foo%']],
          orderBy: {id: 'DESC'},
          limit: 25,
          offset: 10,
          checkPermissions: false
        }
      });

      expect(code.short).toBe(
        "cv api4 Contact.get +s 'id,display_name' +w 'display_name LIKE \"%foo%\"' +o 'id DESC' +l 25@10 checkPermissions=0"
      );
    });

    it('combines limit and offset, and falls back to limit=0 when only offset is set', function() {
      expect(generate({params: {offset: 5}}).short).toBe('cv api4 Contact.get +l 0@5');
      expect(generate({params: {limit: 10}}).short).toBe('cv api4 Contact.get +l 10');
    });

    it('formats array values as JSON for multi-value fields', function() {
      const code = generate({
        action: 'update',
        params: {
          where: [['id', '=', 1]],
          values: {
            'CustomGroup.Field': [1, 2, 3],
            first_name: 'Alice'
          }
        }
      });

      expect(code.short).toBe(
        "cv api4 Contact.update +w 'id = 1' +v 'CustomGroup.Field=[1,2,3]' +v 'first_name=Alice'"
      );
    });

    it('preserves JSON boolean words and strings in array/object values', function() {
      const code = generate({
        action: 'update',
        params: {
          values: {
            'CustomGroup.Flags': [true, false],
            'CustomGroup.Names': ['true', 'false'],
            'CustomGroup.Meta': {enabled: true, name: 'false'}
          }
        }
      });

      expect(code.short).toBe(
        "cv api4 Contact.update +v 'CustomGroup.Flags=[true,false]' +v 'CustomGroup.Names=[\"true\",\"false\"]' +v 'CustomGroup.Meta={\"enabled\":true,\"name\":\"false\"}'"
      );
    });

    it('shell-quotes values containing spaces and single quotes', function() {
      const code = generate({
        params: {
          where: [['display_name', '=', "O'Brien"]],
          values: {first_name: 'Alice', last_name: "O'Brien"}
        },
        action: 'create',
        entity: 'Contact'
      });

      expect(code.short).toBe(
        "cv api4 Contact.create +w 'display_name = \"O'\\''Brien\"' +v 'first_name=Alice' +v 'last_name=O'\\''Brien'"
      );
    });

    it('converts true/false words to 1/0 in cli arguments', function() {
      const code = generate({
        action: 'getFields',
        params: {
          where: [['is_active', '=', true], ['is_deleted', '=', false]],
          loadOptions: true,
          checkPermissions: false
        }
      });

      expect(code.short).toBe(
        "cv api4 Contact.getFields +w 'is_active = 1' +w 'is_deleted = 0' loadOptions=1 checkPermissions=0"
      );
    });

    it('falls back to the generic parameter syntax for compound where clauses', function() {
      const code = generate({
        params: {
          where: [
            ['OR', [
              ['first_name', '=', 'Alice'],
              ['first_name', '=', 'Bob']
            ]]
          ],
          limit: 1
        }
      });

      expect(code.short).toBe(
        'cv api4 Contact.get where=\'[["OR",[["first_name","=","Alice"],["first_name","=","Bob"]]]]\' +l 1'
      );
    });

    it('falls back to the generic parameter syntax for select expressions with spaces', function() {
      const code = generate({
        action: 'get',
        params: {
          select: ['id', 'COUNT(*) AS count'],
          where: [['id', '>', 0]],
          groupBy: ['id'],
          having: [['COUNT(*)', '>', 1]]
        }
      });

      expect(code.short).toBe(
        'cv api4 Contact.get select=\'["id","COUNT(*) AS count"]\' +w \'id > 0\' groupBy=\'["id"]\' having=\'[["COUNT(*)",">",1]]\''
      );
    });

    it('omits all params when none are set', function() {
      expect(generate({params: {}}).short).toBe('cv api4 Contact.get');
    });

  });

  describe('cli long and pipe syntax', function() {
    it('generates long and pipe variants from the same params', function() {
      const code = generate({
        params: {
          select: ['id'],
          where: [['id', '=', 1]],
          limit: 5
        }
      });

      expect(code.long).toBe(
        "cv api4 Contact.get '{\"select\":[\"id\"],\"where\":[[\"id\",\"=\",1]],\"limit\":5}'"
      );
      expect(code.pipe).toBe(
        "echo '{\"select\":[\"id\"],\"where\":[[\"id\",\"=\",1]],\"limit\":5}' | cv api4 Contact.get --in=json"
      );
    });
  });

  describe('php and oop syntax', function() {
    it('generates PHP with escaped values and implicit checkPermissions', function() {
      const code = generate({
        format: 'php',
        params: {
          select: ['id', 'display_name'],
          where: [['display_name', '=', "O'Brien $name"]]
        }
      });

      expect(code.php).toContain("$contacts = civicrm_api4('Contact', 'get', [");
      expect(code.php).toContain("'checkPermissions' => TRUE,");
      expect(code.php).toContain("'display_name'");
      expect(code.php).toContain("\"O'Brien \\$name\"");
      expect(code.php).toMatch(/\);$/);
      expect(code.oop).toContain('\\Civi\\Api4\\Contact::get(TRUE)');
      expect(code.oop).toContain("->addSelect('id', 'display_name')");
      expect(code.oop).toContain("->addWhere('display_name', '=', \"O'Brien \\$name\")");
      expect(code.oop).toContain('->execute();');
    });
  });

  describe('javascript and angular syntax', function() {
    it('generates syntactically valid JS for single and batch calls', function() {
      const code = generate({
        format: 'js',
        params: {
          select: ['id', 'display_name'],
          where: [['display_name', '=', 'Alice']],
          limit: 0
        },
        index: 0
      });

      const singleCall = `('Contact', 'get', {
  select: ["id", "display_name"],
  where: [["display_name", "=", "Alice"]],
  limit: 0
}, 0).then((contact) => {
  // do something with contact array
}, (failure) => {
  // handle failure
});`;
      const batchCalls = `const apiCalls = {};

apiCalls.contact = ['Contact', 'get', {
  select: ["id", "display_name"],
  where: [["display_name", "=", "Alice"]],
  limit: 0
}, 0];

`;

      expect(code.js).toBe('CRM.api4' + singleCall);
      expect(code.js2).toBe(batchCalls + 'CRM.api4(apiCalls).then((apiResults) => {\n  // do something with apiResults.contact array\n}, (failure) => {\n  // handle failure\n});');
      expect(code.ang).toBe('crmApi4' + singleCall);
      expect(code.ang2).toBe(batchCalls + 'crmApi4(apiCalls).then((apiResults) => {\n  // do something with apiResults.contact array\n}, (failure) => {\n  // handle failure\n});');
    });
  });
});
