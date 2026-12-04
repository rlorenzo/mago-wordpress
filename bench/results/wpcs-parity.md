# WPCS test-suite parity

`php bench/wpcs-parity.php ~/Projects/wpcs-src` (WPCS 3.4.1) runs every WPCS sniff test file through
the Mago rule that ports the sniff and compares the lines reported with the lines the sniff's own
`getErrorList()`/`getWarningList()` expect. Levels are not compared. `phpcs:set` directives are
honoured per region. `Recall` is matched / expected; `Extra` is lines Mago reports that WPCS does
not expect (some are Mago being right where the sniff is documented as not yet resolving a case).

Rows for sniffs that `SniffMap` maps to a Mago core rule instead of one of this package's (the
generic ones that name a core rule, such as `no-goto`, `lowercase-keyword` or `array-style`, and
`WordPress.PHP.IniSet` and `WordPress.PHP.DevelopmentFunctions` before #44) measure Mago's
own rules, not this package's. Every other `WordPress.*` row, including `Security.*`, the `DB`
sniffs, `AlternativeFunctions` and `NoSilencedErrors`, measures this package's rule.

Matching is by span (an expected line inside a report's primary span matches) and `RestrictedClasses`
files 2 and 3, which depend on test-only sniff groups, are skipped.

Snapshots below are newest first; the top table is the current state.

Mago 1.63.0, 2026-12-03 (WPCS 3.4.1, phpcs 3.13.6, PHPCSExtra 1.5.1; same result on Mago 1.61.0): the
WordPress rows now include the 47 layout, spacing and indentation sniffs ported in 1.6.0, so 2,603 of
2,674 expected lines match (97 %) with 101 extra reports. 52 of the 71 misses and 89 of the extras are
in test regions that set a sniff property this package has no setting for (`MultipleStatementAlignment`'s
`exact`/`maxColumn`/`alignMultilineItems`, `ArrayDeclarationSpacing`'s single-item options,
`ControlStructureSpacing`'s `blank_line_check`, `ObjectOperatorSpacing`'s `ignoreNewlines`). The other 19
misses are the ones listed under the 2026-10-11 snapshot. The generic rows total 2,748 of 3,280 (84 %) with 262 extras, over many more
sniffs than before. Mago 1.61 reports JSON line numbers from 1, so the harness no longer adds one; the
2026-10 snapshots were taken with the old offset and stay valid.

Mago 1.51.0, 2026-10-15: `UnnecessaryStringConcat`, `DisallowShortArraySyntax`, `DisallowShortTernary`,
`UnnecessaryFinalModifier` and `ForLoopShouldBeWhileLoop` now run through this package's `generic/*` rules instead
of Mago's `no-redundant-string-concat`, `array-style`, `no-shorthand-ternary`, `no-redundant-final` and
`prefer-while-loop`. The generic rows total 975 of 1,138 lines (86 %, up from 84 %) with 29 extra reports (35 before);
`UnnecessaryFinalModifier` goes from 5 to 10 of 10, `DisallowShortArraySyntax` from 0 to 6 of 6 (the harness
did not set the core rule to `long`) and `UnnecessaryStringConcat` from 4 to 7 of 7. The WordPress rows are unchanged.

Mago 1.51.0, 2026-10-11, after #44, #46 and #48: the WordPress total is unchanged at 2,131 of 2,150
lines (99 %), and the extras fall from 30 to 11 because `WordPress.PHP.IniSet` (28 of 28) and
`WordPress.PHP.DevelopmentFunctions` (16 of 16) now run through this package's rules with no extras.
The new generic rows are `Universal.Namespaces.*` and `Universal.UseStatements.*` (the misses are an
intentional parse error and two phpcs 3-only spellings) and `PSR12.Files.FileHeader` at 3 of 17: the
test file mostly expects the spacing codes and `HeaderPosition`, which the port leaves to `mago
format`, and it reports only `IncorrectOrder` and `IncorrectGrouping`.

Mago 1.51.0, 2026-10-11 (WPCS 3.x tests, phpcs 3.13.6, PHPCSExtra): 2,131 of 2,150 expected lines matched
(99 %, up from 89 %) with 11 extra reports (30 before `WordPress.PHP.IniSet` and `DevelopmentFunctions` moved into this package), after the Security, DB, AlternativeFunctions,
NoSilencedErrors and PregQuoteDelimiter ports into this package, which the earlier rows measured as
Mago core rules. The 19 misses are not product gaps:

- `WordPress.WP.Capabilities` (11 lines): the `Undetermined` warning for a capability that is not a
  string literal, which phpcs reports at severity 3 and so hides by default. The rule does not port it.
- `ValidPostTypeSlug` line 40: `register_post_type( /*comment*/, array() )`, a parse error.
- `RestrictedClasses` lines 42 and 63: `\My\DBlayer`, a group the test class defines for itself.
  `RestrictedFunctions` line 94: `myFictionFunction()`, a test-only group as well.
- `PrefixAllGlobals` lines 1 and 10 of file 1 and line 1 of file 4: the invalid-prefix messages WPCS
  reports at the top of the file, once per run. This package reports a rejected prefix once per
  worker, and the harness runs one worker across files.
- `EnqueuedResourceParameters` file 2: a live-coding parse-error test.

The generic rows (`Generic.*`, `Squiz.*`, `PSR2.*`, `PEAR.*`, `Universal.*`, `Modernize.*`) total
961 of 1,138 lines (84 %). Several are deliberately partial ports of the codes `WordPress-Core`
includes (`ControlSignature` only `SpaceAfterCloseBrace`, `SwitchDeclaration` only
`TerminatingComment`, `DoubleQuoteUsage` only `NotRequired`, `Dirname` only `FileConstant`), so their
recall against the whole sniff is low by design.

Mago 1.51.0, 2026-10-01: `no-unescaped-output` now checks `<?= ?>` echo tags and accepts the
WordPress escaping functions (mago#2397), so `WordPress.Security.EscapeOutput` goes from 57 % to 60 %
(101 → 106 matched, 65 → 60 extra). No other row changed.

After Sprint E, 2026-09-30: the `exclude` (group), `custom_test_classes`, `treat_files_as_scoped`,
`allowed_custom_properties`, `is_theme` and `strict_class_file_names` properties now have settings,
so their `phpcs:set` directives are honoured, and `WordPress.Files.FileName` runs the 78 files in
`FileNameUnitTests/` (was 1; the directives before the open tag apply to the whole file). Extras
194 → 176 with 77 more files; no row dropped. Remaining extension-rule extras: the three `.inc`
hyphenation exceptions WPCS adds only in its own tests (FileName), a PHP 7-only namespace and a
parse-error file (GlobalVariablesOverride), `phpinfo()` from Mago's core `no-debug-symbols`, which
has no group setting (DevelopmentFunctions), and PrefixAllGlobals's documented cases.

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.Arrays.ArrayDeclarationSpacing` | 3 | 39 | 33 | 6 | 0 | 85% | ArrayDeclarationSpacingUnitTest.1.inc: no setting for phpcs:set allow_single_item_single_line_associative_arrays, allow_single_item_single_line_explicit_key_arrays; ArrayDeclarationSpacingUnitTest.2.inc: no setting for phpcs:set allow_single_item_single_line_associative_arrays, allow_single_item_single_line_explicit_key_arrays |
| `WordPress.Arrays.ArrayIndentation` | 2 | 192 | 192 | 0 | 0 | 100% | ArrayIndentationUnitTest.2.inc: no setting for phpcs:set tabIndent |
| `WordPress.Arrays.ArrayKeySpacingRestrictions` | 1 | 31 | 31 | 0 | 0 | 100% |  |
| `WordPress.Arrays.MultipleStatementAlignment` | 2 | 202 | 164 | 38 | 89 | 81% | MultipleStatementAlignmentUnitTest.1.inc: no setting for phpcs:set exact, ignoreNewlines, maxColumn, alignMultilineItems; MultipleStatementAlignmentUnitTest.2.inc: no setting for phpcs:set exact, ignoreNewlines, maxColumn, alignMultilineItems |
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 0 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 70 | 0 | 0 | 100% | DirectDatabaseQueryUnitTest.1.inc: 13 phpcs:set directive(s), honoured by region |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 33 | 0 | 0 | 100% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 106 | 0 | 0 | 100% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 2 | 37 | 35 | 2 | 0 | 95% | RestrictedClassesUnitTest.1.inc: 3 phpcs:set directive(s), honoured by region; RestrictedClassesUnitTest.2.inc skipped: test-only sniff groups; RestrictedClassesUnitTest.3.inc skipped: test-only sniff groups |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 8 | 0 | 0 | 100% |  |
| `WordPress.Files.FileName` | 78 | 27 | 27 | 0 | 3 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 96 | 3 | 5 | 97% | PrefixAllGlobalsUnitTest.1.inc: 17 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 55 | 0 | 0 | 100% | ValidHookNameUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; ValidHookNameUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 21 | 20 | 1 | 0 | 95% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 0 | 100% | ValidVariableNameUnitTest.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 0 | 100% | DevelopmentFunctionsUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 0 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 0 | 100% | NoSilencedErrorsUnitTest.inc: 6 phpcs:set directive(s), honoured by region; NoSilencedErrorsUnitTest.inc: no setting for phpcs:set context_length |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 1 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 176 | 0 | 0 | 100% | EscapeOutputUnitTest.1.inc: 6 phpcs:set directive(s), honoured by region |
| `WordPress.Security.NonceVerification` | 8 | 66 | 66 | 0 | 0 | 100% | NonceVerificationUnitTest.1.inc: 13 phpcs:set directive(s), honoured by region |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 106 | 0 | 0 | 100% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WhiteSpace.CastStructureSpacing` | 1 | 7 | 7 | 0 | 0 | 100% |  |
| `WordPress.WhiteSpace.ControlStructureSpacing` | 2 | 29 | 23 | 6 | 0 | 79% | ControlStructureSpacingUnitTest.1.inc: no setting for phpcs:set blank_line_check; ControlStructureSpacingUnitTest.2.inc: no setting for phpcs:set blank_line_check |
| `WordPress.WhiteSpace.OperatorSpacing` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 62 | 0 | 0 | 100% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 0 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 32 | 0 | 0 | 100% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 35 | 0 | 0 | 100% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 22 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 388 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 64 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 0 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 8 | 0 | 0 | 100% | DiscouragedFunctionsUnitTest.1.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 29 | 1 | 0 | 97% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 43 | 0 | 3 | 100% | GlobalVariablesOverrideUnitTest.1.inc: 2 phpcs:set directive(s), honoured by region; GlobalVariablesOverrideUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; GlobalVariablesOverrideUnitTest.4.inc: 2 phpcs:set directive(s), honoured by region; GlobalVariablesOverrideUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.I18n` | 3 | 149 | 149 | 0 | 0 | 100% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 26 | 0 | 0 | 100% | PostsPerPageUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `Generic.CodeAnalysis.AssignmentInCondition` | 6 | 34 | 34 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.EmptyPHPStatement` | 2 | 25 | 25 | 0 | 1 | 100% |  |
| `Generic.CodeAnalysis.EmptyStatement` | 1 | 14 | 14 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.ForLoopShouldBeWhileLoop` | 3 | 3 | 3 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.ForLoopWithTestFunctionCall` | 3 | 14 | 14 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.JumbledIncrementer` | 4 | 10 | 10 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.RequireExplicitBooleanOperatorPrecedence` | 1 | 34 | 31 | 3 | 0 | 91% |  |
| `Generic.CodeAnalysis.UnconditionalIfStatement` | 2 | 5 | 5 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.UnnecessaryFinalModifier` | 2 | 10 | 10 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.UselessOverridingMethod` | 6 | 11 | 11 | 0 | 0 | 100% |  |
| `Generic.ControlStructures.InlineControlStructure` | 7 | 46 | 46 | 0 | 0 | 100% |  |
| `Generic.Files.ByteOrderMark` | 5 | 3 | 3 | 0 | 0 | 100% |  |
| `Generic.Files.OneObjectStructurePerFile` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `Generic.Formatting.SpaceAfterCast` | 2 | 41 | 39 | 2 | 5 | 95% | SpaceAfterCastUnitTest.1.inc: no setting for phpcs:set ignoreNewlines, spacing |
| `Generic.NamingConventions.UpperCaseConstantName` | 5 | 13 | 13 | 0 | 0 | 100% |  |
| `Generic.Formatting.MultipleStatementAlignment` | 1 | 76 | 66 | 10 | 13 | 87% | MultipleStatementAlignmentUnitTest.inc: no setting for phpcs:set maxPadding, alignAtEnd |
| `Generic.PHP.BacktickOperator` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `Generic.PHP.DeprecatedFunctions` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `Generic.PHP.DisallowAlternativePHPTags` | 3 | 12 | 12 | 0 | 0 | 100% |  |
| `Generic.PHP.DisallowShortOpenTag` | 5 | 12 | 12 | 0 | 2 | 100% |  |
| `Generic.PHP.DiscourageGoto` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Generic.PHP.ForbiddenFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Generic.PHP.LowerCaseConstant` | 2 | 38 | 38 | 0 | 0 | 100% |  |
| `Generic.PHP.LowerCaseKeyword` | 1 | 29 | 27 | 2 | 2 | 93% |  |
| `Generic.PHP.LowerCaseType` | 1 | 63 | 62 | 1 | 0 | 98% |  |
| `Generic.Strings.UnnecessaryHeredoc` | 3 | 4 | 4 | 0 | 0 | 100% |  |
| `Generic.Strings.UnnecessaryStringConcat` | 2 | 7 | 5 | 2 | 0 | 71% | UnnecessaryStringConcatUnitTest.1.inc: no setting for phpcs:set allowMultiline, error |
| `Generic.VersionControl.GitMergeConflict` | 7 | 64 | 64 | 0 | 0 | 100% |  |
| `Generic.WhiteSpace.ArbitraryParenthesesSpacing` | 2 | 35 | 19 | 16 | 8 | 54% | ArbitraryParenthesesSpacingUnitTest.1.inc: no setting for phpcs:set spacing, ignoreNewlines |
| `Generic.WhiteSpace.HereNowdocIdentifierSpacing` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Generic.WhiteSpace.IncrementDecrementSpacing` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `Generic.WhiteSpace.LanguageConstructSpacing` | 2 | 40 | 40 | 0 | 0 | 100% |  |
| `NormalizedArrays.Arrays.ArrayBraceSpacing` | 1 | 46 | 26 | 20 | 47 | 57% | ArrayBraceSpacingUnitTest.inc: no setting for phpcs:set keywordSpacing, spacesWhenEmpty, spacesSingleLine, spacesMultiLine |
| `NormalizedArrays.Arrays.CommaAfterLast` | 2 | 25 | 14 | 11 | 11 | 56% | CommaAfterLastUnitTest.1.inc: no setting for phpcs:set singleLine, multiLine |
| `PEAR.Functions.FunctionCallSignature` | 1 | 85 | 83 | 2 | 30 | 98% | FunctionCallSignatureUnitTest.inc: no setting for phpcs:set allowMultipleArguments, requiredSpacesAfterOpen, requiredSpacesBeforeClose |
| `PEAR.NamingConventions.ValidClassName` | 1 | 24 | 24 | 0 | 0 | 100% |  |
| `PSR2.Classes.PropertyDeclaration` | 1 | 53 | 53 | 0 | 0 | 100% |  |
| `PSR2.ControlStructures.ElseIfDeclaration` | 1 | 2 | 2 | 0 | 0 | 100% |  |
| `PSR2.ControlStructures.SwitchDeclaration` | 1 | 37 | 11 | 26 | 0 | 30% |  |
| `PSR2.Files.ClosingTag` | 7 | 5 | 5 | 0 | 0 | 100% |  |
| `PSR2.Methods.MethodDeclaration` | 1 | 20 | 20 | 0 | 0 | 100% |  |
| `Squiz.Classes.SelfMemberReference` | 1 | 17 | 16 | 1 | 0 | 94% |  |
| `Generic.Commenting.DocComment` | 2 | 49 | 24 | 25 | 0 | 49% |  |
| `Squiz.Commenting.BlockComment` | 1 | 38 | 16 | 22 | 0 | 42% |  |
| `Squiz.Commenting.ClassComment` | 1 | 11 | 2 | 9 | 0 | 18% |  |
| `Squiz.Commenting.ClosingDeclarationComment` | 5 | 21 | 10 | 11 | 0 | 48% |  |
| `Squiz.Commenting.DocCommentAlignment` | 1 | 36 | 34 | 2 | 0 | 94% |  |
| `Squiz.Commenting.EmptyCatchComment` | 1 | 6 | 6 | 0 | 0 | 100% |  |
| `Squiz.Commenting.FileComment` | 10 | 15 | 12 | 3 | 0 | 80% |  |
| `Squiz.Commenting.FunctionComment` | 1 | 131 | 35 | 96 | 0 | 27% | FunctionCommentUnitTest.inc: no setting for phpcs:set skipIfInheritdoc, specialMethods |
| `Squiz.Commenting.FunctionCommentThrowTag` | 1 | 13 | 12 | 1 | 0 | 92% |  |
| `Squiz.Commenting.InlineComment` | 1 | 18 | 15 | 3 | 0 | 83% |  |
| `Squiz.Commenting.VariableComment` | 1 | 35 | 6 | 29 | 0 | 17% |  |
| `Squiz.ControlStructures.ControlSignature` | 2 | 48 | 14 | 34 | 0 | 29% | ControlSignatureUnitTest.1.inc: no setting for phpcs:set requiredSpacesBeforeColon |
| `Squiz.Operators.IncrementDecrementUsage` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `Squiz.Operators.ValidLogicalOperators` | 1 | 3 | 3 | 0 | 0 | 100% |  |
| `Squiz.PHP.DisallowMultipleAssignments` | 2 | 9 | 9 | 0 | 0 | 100% |  |
| `Squiz.PHP.DisallowSizeFunctionsInLoops` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `Squiz.PHP.Eval` | 1 | 2 | 2 | 0 | 0 | 100% |  |
| `Squiz.PHP.NonExecutableCode` | 4 | 57 | 57 | 0 | 1 | 100% |  |
| `Squiz.Scope.MethodScope` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Squiz.Strings.ConcatenationSpacing` | 1 | 17 | 9 | 8 | 2 | 53% | ConcatenationSpacingUnitTest.inc: no setting for phpcs:set spacing, ignoreNewlines |
| `Squiz.Strings.DoubleQuoteUsage` | 1 | 13 | 7 | 6 | 0 | 54% |  |
| `Squiz.WhiteSpace.SemicolonSpacing` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `Universal.Arrays.DisallowShortArraySyntax` | 1 | 6 | 6 | 0 | 0 | 100% |  |
| `Universal.Arrays.DuplicateArrayKey` | 1 | 85 | 85 | 0 | 0 | 100% |  |
| `Universal.CodeAnalysis.ConstructorDestructorReturn` | 5 | 24 | 24 | 0 | 2 | 100% |  |
| `Universal.CodeAnalysis.ForeachUniqueAssignment` | 1 | 8 | 8 | 0 | 0 | 100% |  |
| `Universal.CodeAnalysis.NoDoubleNegative` | 1 | 41 | 40 | 1 | 0 | 98% |  |
| `Universal.CodeAnalysis.NoEchoSprintf` | 5 | 6 | 6 | 0 | 0 | 100% |  |
| `Universal.CodeAnalysis.StaticInFinalClass` | 1 | 22 | 22 | 0 | 0 | 100% |  |
| `Universal.ControlStructures.DisallowLonelyIf` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `Universal.Files.SeparateFunctionsFromOO` | 8 | 3 | 2 | 1 | 0 | 67% |  |
| `Universal.Operators.DisallowShortTernary` | 1 | 3 | 3 | 0 | 0 | 100% |  |
| `Universal.Operators.DisallowStandalonePostIncrementDecrement` | 1 | 17 | 15 | 2 | 0 | 88% |  |
| `Universal.Operators.StrictComparisons` | 1 | 3 | 3 | 0 | 0 | 100% |  |
| `Universal.NamingConventions.NoReservedKeywordParameterNames` | 1 | 16 | 16 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.UnusedFunctionParameter` | 3 | 16 | 12 | 4 | 2 | 75% | UnusedFunctionParameterUnitTest.1.inc: no setting for phpcs:set ignoreTypeHints |
| `Squiz.PHP.CommentedOutCode` | 1 | 12 | 11 | 1 | 0 | 92% |  |
| `Modernize.FunctionCalls.Dirname` | 5 | 34 | 18 | 16 | 1 | 53% |  |
| `Universal.UseStatements.NoLeadingBackslash` | 6 | 11 | 11 | 0 | 0 | 100% |  |
| `Universal.WhiteSpace.CommaSpacing` | 9 | 102 | 58 | 44 | 4 | 57% |  |
| `Universal.WhiteSpace.DisallowInlineTabs` | 6 | 65 | 65 | 0 | 0 | 100% |  |
| `Generic.WhiteSpace.DisallowSpaceIndent` | 4 | 79 | 79 | 0 | 0 | 100% |  |
| `Universal.WhiteSpace.PrecisionAlignment` | 21 | 143 | 130 | 13 | 66 | 91% | PrecisionAlignmentUnitTest.12.inc: no setting for phpcs:set ignoreBlankLines; PrecisionAlignmentUnitTest.13.inc: no setting for phpcs:set ignoreBlankLines; PrecisionAlignmentUnitTest.14.inc: no setting for phpcs:set ignoreAlignmentBefore; PrecisionAlignmentUnitTest.15.inc: no setting for phpcs:set ignoreAlignmentBefore; PrecisionAlignmentUnitTest.16.inc: no setting for phpcs:set ignoreAlignmentBefore; PrecisionAlignmentUnitTest.17.inc: no setting for phpcs:set ignoreAlignmentBefore; PrecisionAlignmentUnitTest.19a.inc: no setting for phpcs:set ignoreAlignmentBefore; PrecisionAlignmentUnitTest.19c.inc: no setting for phpcs:set ignoreAlignmentBefore; PrecisionAlignmentUnitTest.2.inc: no setting for phpcs:set indent; PrecisionAlignmentUnitTest.3.inc: no setting for phpcs:set indent; PrecisionAlignmentUnitTest.4.inc: no setting for phpcs:set indent; PrecisionAlignmentUnitTest.6.inc: no setting for phpcs:set indent; PrecisionAlignmentUnitTest.7.inc: no setting for phpcs:set indent; PrecisionAlignmentUnitTest.8.inc: no setting for phpcs:set indent |
| `Generic.WhiteSpace.SpreadOperatorSpacingAfter` | 2 | 10 | 9 | 1 | 9 | 90% | SpreadOperatorSpacingAfterUnitTest.1.inc: no setting for phpcs:set ignoreNewlines, spacing |
| `Squiz.WhiteSpace.CastSpacing` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `Squiz.WhiteSpace.ScopeKeywordSpacing` | 4 | 40 | 40 | 0 | 0 | 100% |  |
| `Generic.WhiteSpace.ScopeIndent` | 4 | 212 | 210 | 2 | 0 | 99% | ScopeIndentUnitTest.1.inc: no setting for phpcs:set tabIndent, exact; ScopeIndentUnitTest.2.inc: no setting for phpcs:set tabIndent, exact; ScopeIndentUnitTest.3.inc: no setting for phpcs:set tabIndent, exact |
| `Squiz.WhiteSpace.SuperfluousWhitespace` | 5 | 21 | 21 | 0 | 2 | 100% | SuperfluousWhitespaceUnitTest.1.inc: no setting for phpcs:set ignoreBlankLines |
| `Generic.Files.LineEndings` | 2 | 2 | 2 | 0 | 0 | 100% |  |
| `PSR2.Files.EndFileNewline` | 14 | 9 | 9 | 0 | 0 | 100% |  |
| `Universal.Namespaces.OneDeclarationPerFile` | 3 | 7 | 6 | 1 | 0 | 86% |  |
| `Universal.Namespaces.DisallowDeclarationWithoutName` | 2 | 2 | 2 | 0 | 0 | 100% |  |
| `Universal.UseStatements.NoUselessAliases` | 1 | 22 | 22 | 0 | 0 | 100% |  |
| `Universal.UseStatements.DisallowMixedGroupUse` | 1 | 11 | 11 | 0 | 0 | 100% |  |
| `Universal.UseStatements.LowercaseFunctionConst` | 2 | 8 | 6 | 2 | 0 | 75% |  |
| `Universal.Constants.UppercaseMagicConstants` | 1 | 16 | 16 | 0 | 0 | 100% |  |
| `Universal.Constants.LowercaseClassResolutionKeyword` | 1 | 2 | 2 | 0 | 0 | 100% |  |
| `Universal.PHP.LowercasePHPTag` | 1 | 3 | 3 | 0 | 0 | 100% |  |
| `Universal.Classes.ModifierKeywordOrder` | 1 | 7 | 5 | 2 | 4 | 71% | ModifierKeywordOrderUnitTest.inc: no setting for phpcs:set order |
| `Universal.Constants.ModifierKeywordOrder` | 1 | 8 | 5 | 3 | 3 | 63% | ModifierKeywordOrderUnitTest.inc: no setting for phpcs:set order |
| `PSR12.Files.FileHeader` | 19 | 17 | 3 | 14 | 0 | 18% |  |
| `PSR12.Keywords.ShortFormTypeKeywords` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `WordPress.WhiteSpace.ObjectOperatorSpacing` | 1 | 12 | 10 | 2 | 0 | 83% | ObjectOperatorSpacingUnitTest.inc: no setting for phpcs:set ignoreNewlines |
| `Universal.Operators.TypeSeparatorSpacing` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `Universal.Attributes.BracketSpacing` | 2 | 39 | 30 | 9 | 24 | 77% | BracketSpacingUnitTest.1.inc: no setting for phpcs:set spacing, ignoreNewlines |
| `Universal.UseStatements.KeywordSpacing` | 5 | 21 | 17 | 4 | 0 | 81% |  |
| `Universal.WhiteSpace.AnonClassKeywordSpacing` | 1 | 19 | 16 | 3 | 4 | 84% | AnonClassKeywordSpacingUnitTest.inc: no setting for phpcs:set spacing |
| `PSR2.Namespaces.NamespaceDeclaration` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Universal.Classes.RequireAnonClassParentheses` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Universal.Attributes.DisallowAttributeParentheses` | 5 | 5 | 5 | 0 | 0 | 100% |  |
| `Generic.Classes.OpeningBraceSameLine` | 1 | 14 | 13 | 1 | 0 | 93% |  |
| `Generic.Formatting.DisallowMultipleStatements` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `PSR2.Classes.ClassDeclaration` | 1 | 49 | 48 | 1 | 0 | 98% |  |
| `PSR12.Classes.ClassInstantiation` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `PSR12.Traits.UseDeclaration` | 1 | 22 | 16 | 6 | 0 | 73% |  |
| `Squiz.PHP.EmbeddedPhp` | 25 | 139 | 109 | 30 | 0 | 78% |  |
| `Universal.Namespaces.DisallowCurlyBraceSyntax` | 1 | 3 | 3 | 0 | 0 | 100% |  |
| `PEAR.Files.IncludingFile` | 1 | 18 | 8 | 10 | 0 | 44% |  |
| `Generic.Functions.FunctionCallArgumentSpacing` | 2 | 34 | 34 | 0 | 0 | 100% |  |
| `Generic.Functions.OpeningFunctionBraceKernighanRitchie` | 3 | 35 | 28 | 7 | 1 | 80% | OpeningFunctionBraceKernighanRitchieUnitTest.1.inc: no setting for phpcs:set checkClosures, checkFunctions |
| `Squiz.Functions.FunctionDuplicateArgument` | 1 | 3 | 3 | 0 | 0 | 100% |  |
| `Squiz.Functions.FunctionDeclarationArgumentSpacing` | 6 | 66 | 59 | 7 | 18 | 89% | FunctionDeclarationArgumentSpacingUnitTest.1.inc: no setting for phpcs:set equalsSpacing, requiredSpacesAfterOpen, requiredSpacesBeforeClose |
| `PSR12.Functions.NullableTypeDeclaration` | 1 | 18 | 17 | 1 | 0 | 94% |  |
| `PSR12.Functions.ReturnTypeDeclaration` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `PSR2.Methods.FunctionClosingBrace` | 1 | 6 | 6 | 0 | 0 | 100% |  |
| `Squiz.Functions.MultiLineFunctionDeclaration` | 1 | 43 | 42 | 1 | 0 | 98% |  |
| **Total** | **207** | **2674** | **2603** | **71** | **101** | **97%** | |
| **Generic sniffs (phpcs tests)** | **356** | **3280** | **2748** | **532** | **262** | **84%** | |

Only reports carrying the mapped rule codes count (Mago's parser/semantics errors on WPCS's
deliberately odd test files no longer count as matches or extras), so numbers from this run on
are slightly lower and exact.

Generic sniffs added (Sprint F), 2026-09-30. The WPCS rows and the WPCS total are unchanged from
the wave-4 table below. The harness now also runs the non-WordPress sniffs mapped in
`Report::SNIFF_RULES` against phpcs's own tests (PHPCSExtra ships none) and totals them on their own
line. The eight `generic/*` rules are this package's ports; the other generic rows measure how
closely a Mago core rule covers a sniff it was not written to mirror:

| Sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `Generic.CodeAnalysis.AssignmentInCondition` | 6 | 34 | 28 | 6 | 8 | 82% |  |
| `Generic.CodeAnalysis.EmptyPHPStatement` | 2 | 25 | 19 | 6 | 1 | 76% |  |
| `Generic.CodeAnalysis.ForLoopShouldBeWhileLoop` | 3 | 3 | 3 | 0 | 1 | 100% |  |
| `Generic.CodeAnalysis.ForLoopWithTestFunctionCall` | 3 | 14 | 14 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.JumbledIncrementer` | 4 | 10 | 10 | 0 | 0 | 100% |  |
| `Generic.CodeAnalysis.RequireExplicitBooleanOperatorPrecedence` | 1 | 34 | 31 | 3 | 0 | 91% |  |
| `Generic.CodeAnalysis.UnconditionalIfStatement` | 2 | 5 | 2 | 3 | 0 | 40% |  |
| `Generic.CodeAnalysis.UnnecessaryFinalModifier` | 2 | 10 | 5 | 5 | 0 | 50% |  |
| `Generic.CodeAnalysis.UselessOverridingMethod` | 6 | 11 | 4 | 7 | 2 | 36% |  |
| `Generic.Files.ByteOrderMark` | 5 | 3 | 3 | 0 | 0 | 100% |  |
| `Generic.Files.OneObjectStructurePerFile` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `Generic.NamingConventions.UpperCaseConstantName` | 5 | 13 | 6 | 7 | 0 | 46% |  |
| `Generic.PHP.BacktickOperator` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `Generic.PHP.DisallowAlternativePHPTags` | 3 | 12 | 12 | 0 | 0 | 100% |  |
| `Generic.PHP.DisallowShortOpenTag` | 5 | 12 | 8 | 4 | 2 | 67% |  |
| `Generic.PHP.DiscourageGoto` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `Generic.PHP.ForbiddenFunctions` | 1 | 4 | 0 | 4 | 0 | 0% |  |
| `Generic.PHP.LowerCaseConstant` | 2 | 38 | 35 | 3 | 12 | 92% |  |
| `Generic.PHP.LowerCaseKeyword` | 1 | 29 | 27 | 2 | 2 | 93% |  |
| `Generic.PHP.LowerCaseType` | 1 | 63 | 42 | 21 | 0 | 67% |  |
| `Generic.Strings.UnnecessaryStringConcat` | 2 | 7 | 4 | 3 | 4 | 57% | UnnecessaryStringConcatUnitTest.1.inc: no setting for phpcs:set allowMultiline, error |
| `Generic.VersionControl.GitMergeConflict` | 7 | 64 | 64 | 0 | 0 | 100% |  |
| `PEAR.NamingConventions.ValidClassName` | 1 | 24 | 5 | 19 | 4 | 21% |  |
| `PSR2.Files.ClosingTag` | 7 | 5 | 4 | 1 | 0 | 80% |  |
| `Squiz.PHP.DisallowMultipleAssignments` | 2 | 9 | 2 | 7 | 0 | 22% |  |
| `Squiz.PHP.DisallowSizeFunctionsInLoops` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `Squiz.PHP.Eval` | 1 | 2 | 2 | 0 | 0 | 100% |  |
| `Universal.Arrays.DisallowShortArraySyntax` | - | - | - | - | - | - | no upstream test |
| `Universal.CodeAnalysis.ForeachUniqueAssignment` | - | - | - | - | - | - | no upstream test |
| `Universal.Operators.DisallowShortTernary` | - | - | - | - | - | - | no upstream test |
| **Total** | **117** | **2132** | **1890** | **242** | **194** | **89%** | |
| **Generic sniffs (phpcs tests)** | **76** | **453** | **352** | **101** | **36** | **78%** | |

After wave 4 (wp-i18n, prepared-sql-placeholders, discouraged-wp-functions, wp-deprecated-functions,
wp-deprecated-classes), 2026-09-30. Every extension rule with a WPCS test is now at 100% except the
accepted cases (test-only sniff groups, `phpcs:set exclude`/`custom_test_classes`/
`treat_files_as_scoped` which have no setting, WPCS's deliberate parse-error files, and severity-3
"undetermined" warnings phpcs hides by default). The rows still short are Mago's core rules:

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 0 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 68 | 2 | 4 | 97% | DirectDatabaseQueryUnitTest.1.inc: no setting for phpcs:set customCacheGetFunctions, customCacheSetFunctions, customCacheDeleteFunctions |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 28 | 5 | 9 | 85% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 106 | 0 | 0 | 100% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 2 | 37 | 35 | 2 | 2 | 95% | RestrictedClassesUnitTest.1.inc: no setting for phpcs:set exclude; RestrictedClassesUnitTest.2.inc skipped: test-only sniff groups; RestrictedClassesUnitTest.3.inc skipped: test-only sniff groups |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 8 | 0 | 0 | 100% |  |
| `WordPress.Files.FileName` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 96 | 3 | 6 | 97% | PrefixAllGlobalsUnitTest.1.inc: 15 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.1.inc: no setting for phpcs:set custom_test_classes; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 55 | 0 | 0 | 100% | ValidHookNameUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; ValidHookNameUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 29 | 28 | 1 | 1 | 97% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 3 | 100% | ValidVariableNameUnitTest.inc: no setting for phpcs:set allowed_custom_properties |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 3 | 100% | DevelopmentFunctionsUnitTest.inc: no setting for phpcs:set exclude |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 0 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 18 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 14 | 100% | NoSilencedErrorsUnitTest.inc: no setting for phpcs:set customAllowedFunctionsList, usePHPFunctionsList, context_length |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 4 | 1 | 2 | 80% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 1 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 101 | 75 | 65 | 57% | EscapeOutputUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region; EscapeOutputUnitTest.1.inc: no setting for phpcs:set customPrintingFunctions |
| `WordPress.Security.NonceVerification` | 8 | 66 | 38 | 28 | 25 | 58% | NonceVerificationUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region; NonceVerificationUnitTest.1.inc: no setting for phpcs:set customNonceVerificationFunctions |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 36 | 70 | 12 | 34% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 20 | 42 | 14 | 32% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 0 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 32 | 0 | 0 | 100% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 35 | 0 | 0 | 100% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 22 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 388 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 64 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 0 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 8 | 0 | 2 | 100% | DiscouragedFunctionsUnitTest.1.inc: no setting for phpcs:set exclude |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 29 | 1 | 0 | 97% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 43 | 0 | 12 | 100% | GlobalVariablesOverrideUnitTest.1.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.3.inc: no setting for phpcs:set treat_files_as_scoped; GlobalVariablesOverrideUnitTest.4.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.6.inc: no setting for phpcs:set treat_files_as_scoped |
| `WordPress.WP.I18n` | 3 | 149 | 149 | 0 | 0 | 100% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 26 | 0 | 1 | 100% | PostsPerPageUnitTest.inc: 3 phpcs:set directive(s), honoured by region; PostsPerPageUnitTest.inc: no setting for phpcs:set exclude |
| **Total** | **117** | **2132** | **1890** | **242** | **194** | **89%** | |

After the shared-code pass (deprecations reported regardless of `minimum-wp-version`, `namespace\`
relative calls skipped everywhere), 2026-09-30:

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 0 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 68 | 2 | 4 | 97% | DirectDatabaseQueryUnitTest.1.inc: no setting for phpcs:set customCacheGetFunctions, customCacheSetFunctions, customCacheDeleteFunctions |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 28 | 5 | 9 | 85% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 53 | 53 | 0 | 50% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 2 | 37 | 35 | 2 | 2 | 95% | RestrictedClassesUnitTest.1.inc: no setting for phpcs:set exclude; RestrictedClassesUnitTest.2.inc skipped: test-only sniff groups; RestrictedClassesUnitTest.3.inc skipped: test-only sniff groups |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 8 | 0 | 0 | 100% |  |
| `WordPress.Files.FileName` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 96 | 3 | 6 | 97% | PrefixAllGlobalsUnitTest.1.inc: 15 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.1.inc: no setting for phpcs:set custom_test_classes; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 55 | 0 | 0 | 100% | ValidHookNameUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; ValidHookNameUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 29 | 28 | 1 | 1 | 97% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 3 | 100% | ValidVariableNameUnitTest.inc: no setting for phpcs:set allowed_custom_properties |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 3 | 100% | DevelopmentFunctionsUnitTest.inc: no setting for phpcs:set exclude |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 0 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 18 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 14 | 100% | NoSilencedErrorsUnitTest.inc: no setting for phpcs:set customAllowedFunctionsList, usePHPFunctionsList, context_length |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 4 | 1 | 2 | 80% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 1 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 101 | 75 | 65 | 57% | EscapeOutputUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region; EscapeOutputUnitTest.1.inc: no setting for phpcs:set customPrintingFunctions |
| `WordPress.Security.NonceVerification` | 8 | 66 | 38 | 28 | 25 | 58% | NonceVerificationUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region; NonceVerificationUnitTest.1.inc: no setting for phpcs:set customNonceVerificationFunctions |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 0 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 0 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 36 | 70 | 12 | 34% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 20 | 42 | 14 | 32% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 0 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 32 | 0 | 0 | 100% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 35 | 0 | 0 | 100% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 20 | 2 | 0 | 91% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 387 | 1 | 0 | 100% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 64 | 0 | 0 | 100% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 0 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 5 | 3 | 2 | 63% | DiscouragedFunctionsUnitTest.1.inc: no setting for phpcs:set exclude |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 29 | 1 | 0 | 97% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 0 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 43 | 0 | 12 | 100% | GlobalVariablesOverrideUnitTest.1.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.3.inc: no setting for phpcs:set treat_files_as_scoped; GlobalVariablesOverrideUnitTest.4.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.6.inc: no setting for phpcs:set treat_files_as_scoped |
| `WordPress.WP.I18n` | 3 | 149 | 120 | 29 | 1 | 81% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 26 | 0 | 1 | 100% | PostsPerPageUnitTest.inc: 3 phpcs:set directive(s), honoured by region; PostsPerPageUnitTest.inc: no setting for phpcs:set exclude |
| **Total** | **117** | **2132** | **1802** | **330** | **195** | **85%** | |

After wave 3 (capital-p-dangit, valid-hook-name, global-variables-override), 2026-09-30:

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 0 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 10 | 0 | 1 | 100% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 68 | 2 | 4 | 97% | DirectDatabaseQueryUnitTest.1.inc: no setting for phpcs:set customCacheGetFunctions, customCacheSetFunctions, customCacheDeleteFunctions |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 28 | 5 | 9 | 85% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 53 | 53 | 0 | 50% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 2 | 37 | 35 | 2 | 2 | 95% | RestrictedClassesUnitTest.1.inc: no setting for phpcs:set exclude; RestrictedClassesUnitTest.2.inc skipped: test-only sniff groups; RestrictedClassesUnitTest.3.inc skipped: test-only sniff groups |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 8 | 0 | 0 | 100% |  |
| `WordPress.Files.FileName` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 96 | 3 | 8 | 97% | PrefixAllGlobalsUnitTest.1.inc: 15 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.1.inc: no setting for phpcs:set custom_test_classes; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 55 | 0 | 0 | 100% | ValidHookNameUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; ValidHookNameUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 29 | 28 | 1 | 2 | 97% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 3 | 100% | ValidVariableNameUnitTest.inc: no setting for phpcs:set allowed_custom_properties |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 4 | 100% | DevelopmentFunctionsUnitTest.inc: no setting for phpcs:set exclude |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 1 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 18 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 14 | 100% | NoSilencedErrorsUnitTest.inc: no setting for phpcs:set customAllowedFunctionsList, usePHPFunctionsList, context_length |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 4 | 1 | 2 | 80% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 2 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 101 | 75 | 65 | 57% | EscapeOutputUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region; EscapeOutputUnitTest.1.inc: no setting for phpcs:set customPrintingFunctions |
| `WordPress.Security.NonceVerification` | 8 | 66 | 38 | 28 | 25 | 58% | NonceVerificationUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region; NonceVerificationUnitTest.1.inc: no setting for phpcs:set customNonceVerificationFunctions |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 1 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 36 | 70 | 12 | 34% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 20 | 42 | 14 | 32% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 1 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 32 | 0 | 0 | 100% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 35 | 0 | 1 | 100% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 20 | 2 | 0 | 91% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 381 | 7 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 63 | 1 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 1 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 1 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 5 | 3 | 3 | 63% | DiscouragedFunctionsUnitTest.1.inc: no setting for phpcs:set exclude |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 29 | 1 | 0 | 97% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 1 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 43 | 0 | 12 | 100% | GlobalVariablesOverrideUnitTest.1.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.3.inc: no setting for phpcs:set treat_files_as_scoped; GlobalVariablesOverrideUnitTest.4.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.6.inc: no setting for phpcs:set treat_files_as_scoped |
| `WordPress.WP.I18n` | 3 | 149 | 120 | 29 | 1 | 81% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 26 | 0 | 1 | 100% | PostsPerPageUnitTest.inc: 3 phpcs:set directive(s), honoured by region; PostsPerPageUnitTest.inc: no setting for phpcs:set exclude |
| **Total** | **117** | **2132** | **1795** | **337** | **216** | **84%** | |

After wave 2 (slow-db-query, enqueued-resource-parameters, class-name-case), 2026-09-30:

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 0 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 10 | 0 | 1 | 100% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 68 | 2 | 4 | 97% | DirectDatabaseQueryUnitTest.1.inc: no setting for phpcs:set customCacheGetFunctions, customCacheSetFunctions, customCacheDeleteFunctions |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 28 | 5 | 9 | 85% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 53 | 53 | 0 | 50% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 2 | 37 | 35 | 2 | 2 | 95% | RestrictedClassesUnitTest.1.inc: no setting for phpcs:set exclude; RestrictedClassesUnitTest.2.inc skipped: test-only sniff groups; RestrictedClassesUnitTest.3.inc skipped: test-only sniff groups |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 8 | 0 | 0 | 100% |  |
| `WordPress.Files.FileName` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 96 | 3 | 8 | 97% | PrefixAllGlobalsUnitTest.1.inc: 15 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.1.inc: no setting for phpcs:set custom_test_classes; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 49 | 6 | 1 | 89% | ValidHookNameUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; ValidHookNameUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 29 | 28 | 1 | 2 | 97% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 3 | 100% | ValidVariableNameUnitTest.inc: no setting for phpcs:set allowed_custom_properties |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 4 | 100% | DevelopmentFunctionsUnitTest.inc: no setting for phpcs:set exclude |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 1 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 18 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 14 | 100% | NoSilencedErrorsUnitTest.inc: no setting for phpcs:set customAllowedFunctionsList, usePHPFunctionsList, context_length |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 4 | 1 | 2 | 80% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 2 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 101 | 75 | 65 | 57% | EscapeOutputUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region; EscapeOutputUnitTest.1.inc: no setting for phpcs:set customPrintingFunctions |
| `WordPress.Security.NonceVerification` | 8 | 66 | 38 | 28 | 25 | 58% | NonceVerificationUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region; NonceVerificationUnitTest.1.inc: no setting for phpcs:set customNonceVerificationFunctions |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 1 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 36 | 70 | 12 | 34% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 20 | 42 | 14 | 32% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 1 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 5 | 27 | 0 | 16% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 18 | 0 | 0 | 100% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 35 | 0 | 1 | 100% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 20 | 2 | 0 | 91% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 381 | 7 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 63 | 1 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 1 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 1 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 5 | 3 | 3 | 63% | DiscouragedFunctionsUnitTest.1.inc: no setting for phpcs:set exclude |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 29 | 1 | 0 | 97% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 0 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 1 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 37 | 6 | 17 | 86% | GlobalVariablesOverrideUnitTest.1.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.3.inc: no setting for phpcs:set treat_files_as_scoped; GlobalVariablesOverrideUnitTest.4.inc: no setting for phpcs:set custom_test_classes; GlobalVariablesOverrideUnitTest.6.inc: no setting for phpcs:set treat_files_as_scoped |
| `WordPress.WP.I18n` | 3 | 149 | 120 | 29 | 1 | 81% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 26 | 0 | 1 | 100% | PostsPerPageUnitTest.inc: 3 phpcs:set directive(s), honoured by region; PostsPerPageUnitTest.inc: no setting for phpcs:set exclude |
| **Total** | **117** | **2132** | **1756** | **376** | **222** | **82%** | |

After wave 1 (posts-per-page, cron-interval, wp-date-time), 2026-09-30:

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 1 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 10 | 0 | 1 | 100% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 68 | 2 | 7 | 97% |  |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 28 | 5 | 11 | 85% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 53 | 53 | 0 | 50% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 2 | 37 | 35 | 2 | 5 | 95% | RestrictedClassesUnitTest.2.inc skipped: test-only sniff groups; RestrictedClassesUnitTest.3.inc skipped: test-only sniff groups |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 4 | 4 | 0 | 50% |  |
| `WordPress.Files.FileName` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 97 | 2 | 19 | 98% | PrefixAllGlobalsUnitTest.1.inc: 15 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 3 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 49 | 6 | 9 | 89% |  |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 29 | 28 | 1 | 2 | 97% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 5 | 100% |  |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 4 | 100% |  |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 1 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 18 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 14 | 100% |  |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 4 | 1 | 2 | 80% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 2 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 104 | 72 | 84 | 59% | EscapeOutputUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.Security.NonceVerification` | 8 | 66 | 38 | 28 | 30 | 58% | NonceVerificationUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 1 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 40 | 66 | 14 | 38% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 20 | 42 | 14 | 32% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 3 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 13 | 19 | 7 | 41% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 7 | 11 | 0 | 39% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 35 | 0 | 1 | 100% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 20 | 2 | 0 | 91% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 381 | 7 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 63 | 1 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 2 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 2 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 5 | 3 | 4 | 63% |  |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 13 | 17 | 1 | 43% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 1 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 2 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 37 | 6 | 20 | 86% |  |
| `WordPress.WP.I18n` | 3 | 149 | 120 | 29 | 1 | 81% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 26 | 0 | 1 | 100% | PostsPerPageUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| **Total** | **117** | **2132** | **1741** | **391** | **299** | **82%** | |

Baseline, 2026-09-30, before any parity fixes (`main` at 997e2ac):

| WPCS sniff | Files | Expected lines | Matched | Missed | Extra | Recall | Notes |
|:---|---:|---:|---:|---:|---:|---:|:---|
| `WordPress.CodeAnalysis.AssignmentInTernaryCondition` | 1 | 11 | 11 | 0 | 1 | 100% |  |
| `WordPress.CodeAnalysis.EscapedNotTranslated` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DateTime.CurrentTimeTimestamp` | 1 | 10 | 4 | 6 | 0 | 40% |  |
| `WordPress.DateTime.RestrictedFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.DB.DirectDatabaseQuery` | 2 | 70 | 67 | 3 | 7 | 96% |  |
| `WordPress.DB.PreparedSQL` | 3 | 33 | 22 | 11 | 17 | 67% |  |
| `WordPress.DB.PreparedSQLPlaceholders` | 1 | 106 | 50 | 56 | 1 | 47% | PreparedSQLPlaceholdersUnitTest.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.DB.RestrictedClasses` | 4 | 73 | 37 | 36 | 6 | 51% |  |
| `WordPress.DB.RestrictedFunctions` | 1 | 42 | 41 | 1 | 0 | 98% |  |
| `WordPress.DB.SlowDBQuery` | 1 | 8 | 4 | 4 | 0 | 50% |  |
| `WordPress.Files.FileName` | 1 | 1 | 1 | 0 | 0 | 100% |  |
| `WordPress.NamingConventions.PrefixAllGlobals` | 9 | 99 | 97 | 2 | 20 | 98% | PrefixAllGlobalsUnitTest.1.inc: 15 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.3.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.4.inc: 4 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.5.inc: 1 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.6.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.7.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.8.inc: 2 phpcs:set directive(s), honoured by region; PrefixAllGlobalsUnitTest.9.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.NamingConventions.ValidFunctionName` | 2 | 29 | 29 | 0 | 3 | 100% |  |
| `WordPress.NamingConventions.ValidHookName` | 3 | 55 | 49 | 6 | 9 | 89% |  |
| `WordPress.NamingConventions.ValidPostTypeSlug` | 2 | 29 | 24 | 5 | 6 | 83% |  |
| `WordPress.NamingConventions.ValidVariableName` | 1 | 70 | 70 | 0 | 5 | 100% |  |
| `WordPress.PHP.DevelopmentFunctions` | 1 | 16 | 16 | 0 | 4 | 100% |  |
| `WordPress.PHP.DiscouragedPHPFunctions` | 1 | 24 | 24 | 0 | 1 | 100% |  |
| `WordPress.PHP.DontExtract` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.IniSet` | 1 | 28 | 28 | 0 | 18 | 100% |  |
| `WordPress.PHP.NoSilencedErrors` | 1 | 29 | 29 | 0 | 14 | 100% |  |
| `WordPress.PHP.PregQuoteDelimiter` | 1 | 5 | 4 | 1 | 2 | 80% |  |
| `WordPress.PHP.RestrictedPHPFunctions` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.PHP.StrictInArray` | 1 | 15 | 15 | 0 | 2 | 100% |  |
| `WordPress.PHP.TypeCasts` | 1 | 10 | 10 | 0 | 0 | 100% |  |
| `WordPress.PHP.YodaConditions` | 1 | 19 | 19 | 0 | 0 | 100% |  |
| `WordPress.Security.EscapeOutput` | 23 | 176 | 88 | 88 | 91 | 50% | EscapeOutputUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.Security.NonceVerification` | 8 | 66 | 38 | 28 | 30 | 58% | NonceVerificationUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.Security.PluginMenuSlug` | 1 | 5 | 5 | 0 | 1 | 100% |  |
| `WordPress.Security.SafeRedirect` | 1 | 4 | 4 | 0 | 1 | 100% |  |
| `WordPress.Security.ValidatedSanitizedInput` | 5 | 106 | 40 | 66 | 14 | 38% | ValidatedSanitizedInputUnitTest.1.inc: 5 phpcs:set directive(s), honoured by region |
| `WordPress.WP.AlternativeFunctions` | 1 | 62 | 20 | 42 | 14 | 32% | AlternativeFunctionsUnitTest.inc: 10 phpcs:set directive(s), honoured by region |
| `WordPress.WP.Capabilities` | 5 | 48 | 37 | 11 | 3 | 77% | CapabilitiesUnitTest.1.inc: 4 phpcs:set directive(s), honoured by region |
| `WordPress.WP.CapitalPDangit` | 2 | 32 | 4 | 28 | 10 | 13% |  |
| `WordPress.WP.ClassNameCase` | 1 | 18 | 7 | 11 | 0 | 39% |  |
| `WordPress.WP.CronInterval` | 1 | 35 | 1 | 34 | 8 | 3% | CronIntervalUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| `WordPress.WP.DeprecatedClasses` | 2 | 22 | 20 | 2 | 0 | 91% |  |
| `WordPress.WP.DeprecatedFunctions` | 2 | 388 | 381 | 7 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameters` | 1 | 64 | 63 | 1 | 1 | 98% |  |
| `WordPress.WP.DeprecatedParameterValues` | 2 | 28 | 28 | 0 | 2 | 100% |  |
| `WordPress.WP.DiscouragedConstants` | 1 | 20 | 20 | 0 | 2 | 100% |  |
| `WordPress.WP.DiscouragedFunctions` | 2 | 8 | 5 | 3 | 4 | 63% |  |
| `WordPress.WP.EnqueuedResourceParameters` | 2 | 30 | 13 | 17 | 1 | 43% |  |
| `WordPress.WP.EnqueuedResources` | 2 | 28 | 28 | 0 | 1 | 100% |  |
| `WordPress.WP.GetMetaSingle` | 1 | 12 | 12 | 0 | 2 | 100% |  |
| `WordPress.WP.GlobalVariablesOverride` | 8 | 43 | 37 | 6 | 20 | 86% |  |
| `WordPress.WP.I18n` | 3 | 149 | 120 | 29 | 1 | 81% | I18nUnitTest.1.inc: 8 phpcs:set directive(s), honoured by region; I18nUnitTest.2.inc: 2 phpcs:set directive(s), honoured by region |
| `WordPress.WP.PostsPerPage` | 1 | 26 | 6 | 20 | 1 | 23% | PostsPerPageUnitTest.inc: 3 phpcs:set directive(s), honoured by region |
| **Total** | **119** | **2168** | **1644** | **524** | **328** | **76%** | |
