import { isRoundTrip, tripPlaces, tripRoute, tripRouteSummary } from '@/features/operations/tripPresentation';
import { matchPlaces, placeLabel, squash, type Place } from '@/features/operations/LocationSelect';

const load = (sequence: number, from: string, to: string) => ({ sequence, origin_name_snapshot: from, destination_name_snapshot: to });

describe('trip route', () => {
  const round = { origin_name_snapshot: 'Amreli', destination_name_snapshot: 'Amreli', load_places: [load(2, 'Ankleshwar', 'Ahmedabad'), load(1, 'Amreli', 'Ankleshwar'), load(4, 'Deesa', 'Amreli'), load(3, 'Ahmedabad', 'Deesa')] };

  it('lists every place of a round trip once, in the recorded order', () => {
    expect(tripPlaces(round)).toEqual(['Amreli', 'Ankleshwar', 'Ahmedabad', 'Deesa', 'Amreli']);
    expect(tripRoute(round)).toBe('Amreli → Ankleshwar → Ahmedabad → Deesa → Amreli');
    expect(isRoundTrip(tripPlaces(round))).toBe(true);
  });

  it('never shows only Amreli → Amreli when places lie between', () => {
    expect(tripRouteSummary(round)).toEqual({ text: 'Amreli → Ankleshwar → Ahmedabad → Deesa → Amreli', between: 3, round: true });
    const long = { load_places: ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'A'].slice(0, 7).map((place, index, all) => load(index + 1, place, all[index + 1] ?? 'A')) };
    expect(tripRouteSummary(long)).toMatchObject({ text: 'A → … → A', between: 6, round: true });
  });

  it('keeps a single route and does not invent places', () => {
    const single = { origin_name_snapshot: 'Surat', destination_name_snapshot: 'Deesa', load_places: [load(1, 'Surat', 'Deesa')] };
    expect(tripRoute(single)).toBe('Surat → Deesa');
    expect(isRoundTrip(tripPlaces(single))).toBe(false);
    expect(tripRoute({})).toBe('');
  });

  it('joins loads that start where the last one ended and keeps a break in the chain', () => {
    expect(tripPlaces({ load_places: [load(1, 'A', 'B'), load(2, 'C', 'D')] })).toEqual(['A', 'B', 'C', 'D']);
  });
});

describe('place choices', () => {
  const place = (name: string, city = '', state = '', used = 0): Place => ({ id: name + city + state, name, city, state, used });

  it('tells apart places with the same name and matches city, state and spacing', () => {
    const list = [place('Amreli', 'Amreli', 'Gujarat'), place('Amreli', '', 'Other'), place('Godown 4', 'Ahmedabad', 'Gujarat')];
    expect(list.map(placeLabel)).toEqual(['Amreli, Gujarat', 'Amreli, Other', 'Godown 4, Ahmedabad, Gujarat']);
    expect(matchPlaces(list, '  ahmed ').map((p) => p.name)).toEqual(['Godown 4']);
    expect(matchPlaces(list, 'amreli  gujarat')).toHaveLength(1);
    expect(squash('  New   Delhi ')).toBe('New Delhi');
  });

  it('matches names typed in Hindi or Gujarati', () => {
    expect(matchPlaces([place('અમરેલી', 'Amreli'), place('दिल्ली')], 'દિલ્હી')).toHaveLength(0);
    expect(matchPlaces([place('અમરેલી', 'Amreli'), place('दिल्ली')], 'अमर')).toHaveLength(0);
    expect(matchPlaces([place('અમરેલી', 'Amreli'), place('दिल्ली')], 'દિલ')).toHaveLength(0);
    expect(matchPlaces([place('અમરેલી', 'Amreli'), place('दिल्ली')], 'दिल्')).toHaveLength(1);
  });
});
