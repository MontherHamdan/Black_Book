const test = require('node:test');
const assert = require('node:assert/strict');
const {parse, mapLine} = require('../../public/js/workshop-message.js');

test('single message preserves both sides, price, a shared trim colour and exact text', () => {
    const sample = [
        'مَيّ المثال', '—', 'وشاح مخمل أسود تطريز ذهبي', 'اليمين : مَيّ المثال. 2026',
        'يسار : هندسةو عمارة.  eng', 'الخلف :الحمدلله', 'متل الصورة', '',
        'طاقية سادة/ مثلث / شرشوبة ذهبي', '———————', '١٠د', 'عمان لقويسمة', 'مؤسسة المثال',
        '٠٧٩٠٠٠٠٠٠١', '+962 7 8000 0002'
    ].join(' \\\n');
    const {members:[m],address} = parse(sample);
    assert.equal(m.customer,'مَيّ المثال');
    assert.equal(m.phone,'0790000001');
    assert.equal(m.second_phone,'0780000002');
    assert.deepEqual(address,['عمان لقويسمة','مؤسسة المثال']);
    assert.equal(m.agreed,'10');
    assert.equal(m.lines.length,2);
    const [sash,cap] = m.lines;
    assert.equal(sash.choices['لون الأطراف والكتابة'],'ذهبي');
    assert.equal(sash.choices['نوع الوشاح'],'ملكي');
    assert.equal(sash.choices['نوع القماش'],'مخمل');
    assert.equal(sash.answers['يمين'],'مَيّ المثال. 2026');
    assert.equal(sash.answers['شمال'],'هندسةو عمارة.  eng');
    assert.equal(sash.answers['من الخلف'],'الحمدلله');
    assert.deepEqual(cap.notes,['شرشوبة ذهبي']);
    assert.equal(cap.choices['التطريز'],'سادة');
});

test('missing sash type selects the regular catalog option without defaulting fabric', () => {
    const [line] = parse('وشاح').members[0].lines;
    assert.deepEqual(line.choices, {'نوع الوشاح':'عادي'});
    const warnings = [];
    const mapped = mapLine(line, [{kind:'sash',id:'5',name:'الوشاح',options:[
        {id:3,name:'نوع الوشاح',required:true,values:[{id:'8',name:'ملكي'},{id:'9',name:'عادي'}]}
    ]}], warnings);
    assert.equal(mapped.options[3], '9');
    assert.deepEqual(warnings, []);
});

test('defaults each sash independently after reading explicit types and back artwork', () => {
    const {members} = parse(['١)وشاح مخمل أسود تطريز ذهبي', 'يمين: ليان', 'وشاح أمريكي أسود وكموني',
        '٢)وشاح مخمل ملوكي', 'وشاح مخمل', 'الخلف: الحمدلله', '٣)وشاح ملكي', 'وشاح', 'الخلف: فارغ'].join('\n'));
    assert.deepEqual(members.map(m => m.lines.map(l => l.choices['نوع الوشاح'])),
        [['عادي', undefined], ['ملكي', 'ملكي'], ['ملكي', 'عادي']]);
    assert.equal(members[0].lines[0].choices['نوع القماش'], 'مخمل');
    assert.ok(!members[1].warnings.some(w => w.includes('ورد عادي')));
});

test('numbered extra plain caps belong to the named customer when the other side is a faculty', () => {
    const message = ['نور المثال', '_____', '1)وشاح مخمل خمرري تطريز بيج', 'بدون بريم',
        'يمين: كلية التمريض ٢٠٢٧', 'شمال: نور المثال', 'طاقية سادة/ مثلث / شرشوبة اسود', '(بروش ذهبي)',
        '2)طاقية سادة(خمري مخمل)/ مثلث / شرشوبة بيج', '———————', '11د',
        'الكرك الحسينيه', '٠٧٩٠٠٠٠٠٠١', '٠٧٩٠٠٠٠٠٠٢'].join('\n');
    for (const text of [message, message.replaceAll(')', '\\)').replaceAll('_','\\_').replaceAll('\n','\\\n')]) {
        const draft = parse(text);
        assert.equal(draft.members.length, 1);
        const [m] = draft.members;
        assert.equal(m.customer, 'نور المثال');
        assert.equal(m.agreed, '11');
        assert.equal(draft.total, '');
        assert.deepEqual([m.phone, m.second_phone], ['0790000001','0790000002']);
        assert.deepEqual(m.lines.map(l => l.kind), ['sash','cap','cap']);
        assert.deepEqual(m.lines[0].answers, {'يمين':'كلية التمريض ٢٠٢٧','شمال':'نور المثال'});
        assert.equal(m.lines[0].color,'خمري');
        assert.ok(m.lines[0].notes.includes('بدون بريم'));
        assert.match(m.lines[1].notes.join(' '),/بروش ذهبي/);
        assert.match(m.lines[2].notes.join(' '),/خمري مخمل/);
        assert.match(m.lines[2].notes.join(' '),/شرشوبة بيج/);
    }
});

test('customer names take priority over artwork, and separate students stay separate', () => {
    const one = parse('اسم العميل: زينة المثال\n1) وشاح\nيمين: ندى\nشمال: التمريض');
    assert.equal(one.members[0].customer, 'زينة المثال');
    const students = parse('فوج التخرج\n1)وشاح\nيمين: كلية التمريض ٢٠٢٧\nشمال: نور المثال\n2)وشاح\nيمين: سارة\nشمال: علوم');
    assert.deepEqual(students.members.map(m => m.customer),['نور المثال','سارة']);
    assert.equal(parse('وشاح\nيمين: كلية التمريض ٢٠٢٧').members[0].customer,'');
    const first = 'نور المثال\n1)وشاح\nيمين: نور المثال\nشمال: التمريض\n';
    for (const second of ['2)سارة\nطاقية سادة', '2)طاقية مطرزة\nمن الجنب: سارة',
        '٨د\n2)طاقية سادة\n٣د', '0790000001\n2)طاقية سادة\n0790000002']) {
        assert.equal(parse(first + second).members.length, 2);
    }
});

test('four numbered sections make four students with eight pieces and one total', () => {
    const sample = ['فوج التخرج','كود المجموعة: TEST-1',...['لينا','مريم','روان','دينا'].map((name,i) =>
        (i+1)+')وشاح *مخمل* أسود تطريز أبيض\n'+name+'\nالمُراقبة الصحية 2𓂆26\nطاقية مطرزة ابيض/ مثلث / شرشوبة اسود\nمن الجنب: '+name+'\n='+[19,19,19,21][i]),
        '🔸 هيك إن شاء الله حسابك: 78','اربد، كلية المثال','0790000001','0790000002'].join('\n');
    const draft = parse(sample);
    assert.equal(draft.total,'78');
    assert.equal(draft.code,'TEST-1');
    assert.deepEqual(draft.members.map(m=>m.agreed),['19','19','19','21']);
    for (const m of draft.members) {
        assert.equal(m.lines.length,2);
        assert.equal(m.lines[0].answers['شمال'],'المُراقبة الصحية 2𓂆26');
        assert.equal(m.lines[1].answers['على الجنب'],m.customer);
        assert.equal(m.phone,'0790000001');
        assert.equal(m.second_phone,'0790000002');
    }
});

test('a final decimal is the group total even with partial student prices and an unnumbered first student', () => {
    const sash = 'وشاح مخمل أسود تطريز ذهبي\nيمين: اسم\nشمال: الفنون ٢٠٢٧';
    const cap = 'طاقية مطرزة / مثلث / شرشوبة ذهبي\nمن الجنب: اسم';
    const pair = 'وشاح أمريكي أسود وكموني\n' + sash + '\n' + cap;
    const message = ['الطالبة الأولى', sash, '٢-'+sash, cap, '٣-'+sash,
        '٤-'+sash, cap, '٢٠د', '٥-'+pair, '٢٧د', '٦-'+pair, '——-'].join('\n');
    for (const first of ['1-', '']) {
        for (const price of ['60,50', '60.50', '٦٠٫٥٠', '٦٠،٥٠', '60,50 د']) {
            const draft = parse(first + message + '\n' + price + '  \n');
            assert.equal(draft.total, '60.50');
            assert.deepEqual(draft.members.map(m => m.agreed), ['', '', '', '20', '27', '']);
            assert.deepEqual(draft.members.map(m => m.lines.length), [1,2,1,2,3,3]);
            assert.equal(draft.members[5].lines.at(-1).answers['على الجنب'], 'اسم');
        }
    }
});

test('bare decimal prices do not replace robe heights, graduation years or individual prices', () => {
    assert.equal(parse('طاقية سادة\n60,50').members[0].agreed, '60.50');
    const robes = parse('1. روب أسود\n2. روب أسود\n1,76');
    assert.equal(robes.total, '');
    assert.equal(robes.members[1].lines[0].answers['الطول'], 176);
    assert.equal(parse('1. وشاح\n2. طاقية مطرزة\nمن فوق:\n2027').total, '');
    const priced = parse('1. وشاح\n١٠د\n2. طاقية\n١٢,٥٠د');
    assert.equal(priced.total, '');
    assert.deepEqual(priced.members.map(m => m.agreed), ['10','12.50']);
});

test('individual numbers override group contact and do not leak across members', () => {
    const draft = parse('0790000000\n١. سارة\nروب أسود\n٧د\n0790000001\n٢. لينا\nروب أسود\n٨د\n0790000002');
    assert.deepEqual(draft.members.map(m => m.phone),['0790000001','0790000002']);
    assert.deepEqual(draft.members.map(m => m.agreed),['7','8']);
    assert.deepEqual(draft.members.map(m => m.second_phone),['0790000000','0790000000']);
    const shared = parse('1. روب أسود\n2. روب كحلي\n+962790000001\n0790000001');
    assert.ok(shared.members.every(m => m.phone === '0790000001' && !m.second_phone));
    const partial = parse('0790000000\n١. سارة\nروب\n٢. لينا\nروب\n0790000002');
    assert.deepEqual(partial.members.map(m => m.phone),['0790000000','0790000002']);
    assert.deepEqual(partial.members.map(m => m.second_phone),['','0790000000']);
});

test('previous robe stays inside this message, supports metres and overrides', () => {
    const result = parse('1. روب أسود\nالطول : ١٫٧٦\nالوزن: 65 كغ\n2. روب\nنفس السابق\nوزن 70\n3. روب نفس السابق\n4. روب أسود\n1.82');
    const robes = result.members.map(m => m.lines[0]);
    assert.deepEqual(robes.map(m => m.answers['الطول']),[176,176,176,182]);
    assert.deepEqual(robes.map(m => m.answers['الوزن']),[65,70,70,undefined]);
    assert.equal(robes[2].color,'اسود');
    assert.equal(parse('1. روب أسود\nطول 1.76\n2. نفس السابق').members[1].lines[0].answers['الطول'],176);
    assert.deepEqual(parse('روب نفس السابق').members[0].lines[0].answers,{});
});

test('cap exterior and specific tassel are kept on one item even if the catalog lacks exterior', () => {
    const m = parse('طقية دائرة مطرز من الخارج. سامي\nشرشوبة ذهبي طويل').members[0];
    const result = mapLine(m.lines[0],[{kind:'cap',id:'4',answers:[],options:[
        {id:2,name:'شكل الطاقية',values:[{name:'مدور',id:'7'}]},
        {id:5,name:'التطريز',values:[{name:'مطرّز',id:'9'}]},
    ]}],m.warnings);
    assert.equal(m.lines.length,1);
    assert.deepEqual(result.options,{2:'7',5:'9'});
    assert.match(result.details,/من الخارج · سامي/);
    assert.match(result.details,/شرشوبة ذهبي طويل/);
});

test('skip production slips, cancellations and negative options', () => {
    for (const message of ['1. ذهبي | مثلث | من فوق: ليان','وشاح مخمل\nالطلبات معه:\nليان','الغي الطاقية','تعديل السعر والطلب\nوشاح']) {
        assert.ok(parse(message).error);
    }
    const m = parse('وشاح عادي أسود تطريز فضي\nيمين: أمل\nالخلف: فااارغ\nبدون طاقية').members[0];
    assert.equal(m.lines.length,1);
    assert.equal(m.lines[0].choices['نوع الوشاح'],'عادي');
    assert.equal(m.lines[0].answers['من الخلف'],undefined);
});

test('prices, unpaid, paid and outstanding amounts are distinct', () => {
    const first = parse('روب\n[السعر: 13د]\nالعربون غير مدفوع ٣د\nالمتبقي ١٠د').members[0];
    assert.equal(first.agreed,'13');
    assert.equal(first.deposit,'3');
    assert.equal(first.deposit_paid,'0');
    const second = parse('روب\n25د\nعربون ٥٫٥ مدفوع\nالمتبقي ١٩٫٥').members[0];
    assert.equal(second.agreed,'25');
    assert.equal(second.deposit,'5.5');
    assert.equal(second.deposit_paid,'1');
});

test('deposit status on a separate line retains the amount and does not charge twice', () => {
    for (const [status, paid] of [['مدفوع','1'],['مش مدفوع','0'],['غير مدفوع','0']]) {
        const m = parse('روب\n١٠د\nالعربون ٥د\n'+status).members[0];
        assert.deepEqual([m.agreed,m.deposit,m.deposit_paid],['10','5',paid]);
    }
});

test('different products and multiline artwork survive one section', () => {
    const m = parse('وشاح أمريكي أسود وكموني\nوشاح ملكي مخمل أسود تطريز أحمر\nيمين: غَيَدْ\nشمال: LIS\nطاقية مطرزة / مثلث\nمخفي( من الداخل ): A.S\nمن فوق:\nI did it\n2027').members[0];
    assert.deepEqual(m.lines.map(l=>l.kind),['american_sash','sash','cap']);
    assert.equal(m.lines[2].answers['من الداخل'],'A.S');
    assert.equal(m.lines[2].answers['من الأعلى'],'I did it\n2027');
});

test('satin is a fabric and can be combined with either sash shape', () => {
    const catalog = [{kind:'sash', id:'7', options:[
        {id:3, name:'نوع الوشاح', values:[{id:1,name:'عادي'}, {id:2,name:'ملكي'}]},
        {id:4, name:'نوع القماش', values:[{id:3,name:'عادي'}, {id:4,name:'مخمل'}]}
    ]}];
    const warnings = [];
    const regular = parse('وشاح ستان').members[0].lines[0];
    const royal = parse('وشاح ملكي\nساتان').members[0].lines[0];
    assert.deepEqual(mapLine(regular, catalog, warnings).options, {3:1,4:3});
    catalog[0].options[1].values.push({id:5,name:'ساتان'});
    assert.deepEqual(mapLine(royal, catalog, warnings).options, {3:2,4:5});
    assert.deepEqual(warnings, []);
});

test('plain sash uses sewn silver trim and contradictory writing stays visible for review', () => {
    const product = {kind:'sash', id:3, colors:[{name:'أسود',id:5}],
        options:[{id:4, name:'لون الأطراف والكتابة', values:[{name:'فضي',id:7}]}], answers:[{id:6,name:'يمين'}]};
    const text = 'سامر\nوشاح سادة مخمل أسود الأطراف سيلفر';
    const warnings = [];
    const first = mapLine(parse(text).members[0].lines[0], [product], warnings);
    assert.equal(first.plain, 1);
    assert.equal(first.options[4], 7);
    const second = mapLine(parse(text + '\nيمين: سامر').members[0].lines[0], [product], warnings);
    assert.equal(second.plain, undefined);
    assert.equal(second.answers[6], 'سامر');
    assert.ok(warnings.some(w => w.includes('سادة مع كتابة')));
});
