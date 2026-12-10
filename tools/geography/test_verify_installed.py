import unittest

from verify_installed import verify_parents


class VerifyInstalledTest(unittest.TestCase):
    def test_detects_misassigned_settlement_when_country_and_row_count_match(self):
        expected = {('fixture', 'place-a'): 'LT-VL', ('fixture', 'place-b'): 'LT-KU'}
        installed = [('fixture', 'place-a', 'LT-KU'), ('fixture', 'place-b', 'LT-VL')]

        with self.assertRaisesRegex(ValueError, 'LT-VL'):
            verify_parents(expected, installed, 'LT settlements')

    def test_detects_missing_source_identity_even_with_an_extra_manual_entry(self):
        expected = {('fixture', 'place-a'): 'LT-VL'}
        installed = [(None, None, 'LT-VL')]

        with self.assertRaisesRegex(ValueError, 'place-a'):
            verify_parents(expected, installed, 'LT settlements')

    def test_keeps_manual_entries_and_direct_microstate_settlements(self):
        expected = {('fixture', 'place-a'): None}
        installed = [('fixture', 'place-a', None), (None, None, None)]

        self.assertEqual(1, verify_parents(expected, installed, 'VA settlements'))


if __name__ == '__main__':
    unittest.main()
