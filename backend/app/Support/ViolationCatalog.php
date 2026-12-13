<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ViolationCatalog
{
    public static function types(): array
    {
        return [
            ['name' => 'Uttering Profanities/Swearwords', 'category' => 'First Level'],
            ['name' => 'Sharing Fake News or False Information', 'category' => 'First Level'],
            ['name' => 'Disruptive Behavior or Pranks', 'category' => 'First Level'],
            ['name' => "Grabbing Other Learners' Belongings", 'category' => 'First Level'],
            ['name' => 'Simple Vandalism (Damage Not More Than PHP 500)', 'category' => 'First Level'],
            ['name' => 'Punching or Pinching Without Serious Physical Injuries', 'category' => 'First Level'],
            ['name' => 'Fighting Without Serious Physical Injuries', 'category' => 'First Level'],
            ['name' => 'Possession or Concealment of Liquor, Toxic Substances, Cigarettes/E-cigarettes, Vapes, or Pornographic Materials', 'category' => 'First Level'],
            ['name' => 'Stalking', 'category' => 'Second Level'],
            ['name' => 'Catcalling, Wolf-Whistling, or Gender-Based Harassment', 'category' => 'Second Level'],
            ['name' => 'Assault or Slight Physical Injuries (1-9 Days)', 'category' => 'Second Level'],
            ['name' => 'Theft or Stealing', 'category' => 'Second Level'],
            ['name' => 'Intimidation or Threats', 'category' => 'Second Level'],
            ['name' => 'Gambling or Possession of Gambling Materials', 'category' => 'Second Level'],
            ['name' => 'Smoking Cigarettes or E-cigarettes', 'category' => 'Second Level'],
            ['name' => 'Serious Vandalism', 'category' => 'Second Level'],
            ['name' => 'Offensive Physical or Sexual Gestures', 'category' => 'Second Level'],
            ['name' => 'Joining, Organizing, or Recruiting for Fraternities, Sororities, Gangs, or Similar Organizations', 'category' => 'Third Level'],
            ['name' => 'Cheating or Dishonesty During Examinations', 'category' => 'Third Level'],
            ['name' => 'Bomb Threats or Threatening Jokes', 'category' => 'Third Level'],
            ['name' => 'Serious Physical Injuries (10 or More Days)', 'category' => 'Third Level'],
            ['name' => 'Use, Possession, Sale, or Sharing of Prohibited Drugs', 'category' => 'Third Level'],
            ['name' => 'Drinking Liquor or Coming to School Intoxicated', 'category' => 'Third Level'],
            ['name' => 'Acts of Lasciviousness or Groping', 'category' => 'Third Level'],
            ['name' => 'Sexual Exploitation, Sexual Assault, or Rape', 'category' => 'Third Level'],
            ['name' => 'Carrying or Concealing Deadly Weapons', 'category' => 'Third Level'],
            ['name' => 'Homicide or Murder', 'category' => 'Third Level'],
            ['name' => 'Hazing', 'category' => 'Third Level'],
            ['name' => 'Qualified Stalking or Unwanted Physical Touching', 'category' => 'Third Level'],
            ['name' => 'Gender-Based Online Sexual Abuse or Harassment', 'category' => 'Third Level'],
            ['name' => 'Sharing Degrading Videos or Images', 'category' => 'Third Level'],
            ['name' => 'Sharing Sexual Content for Profit', 'category' => 'Third Level'],
            ['name' => 'Improper or Incomplete School Uniform', 'category' => 'School Policy'],
            ['name' => 'Prohibited Clothing or Attire', 'category' => 'School Policy'],
            ['name' => 'Grooming Policy Violation', 'category' => 'School Policy'],
            ['name' => 'Jewelry or Accessories Policy Violation', 'category' => 'School Policy'],
            ['name' => 'Failure to Wear Student ID and Official Lanyard', 'category' => 'School Policy'],
            ['name' => 'Tampering With, Switching, or Lending a Student ID', 'category' => 'School Policy'],
            ['name' => 'Repeated Tardiness', 'category' => 'School Policy'],
            ['name' => 'Excessive or Unexcused Absences', 'category' => 'School Policy'],
            ['name' => 'Failure to Follow Absence Requirements', 'category' => 'School Policy'],
            ['name' => 'Physical Bullying', 'category' => 'Bullying'],
            ['name' => 'Psychological or Emotional Bullying', 'category' => 'Bullying'],
            ['name' => 'Verbal Bullying', 'category' => 'Bullying'],
            ['name' => 'Cyber-Bullying', 'category' => 'Bullying'],
            ['name' => 'Social Bullying', 'category' => 'Bullying'],
            ['name' => 'Gender-Based Bullying', 'category' => 'Bullying'],
            ['name' => 'Other Forms of Bullying', 'category' => 'Bullying'],
            ['name' => 'Extortion of Money, Food, or Possessions', 'category' => 'Bullying'],
            ['name' => 'Retaliation for Reporting or Witnessing Bullying', 'category' => 'Bullying'],
            ['name' => 'False Accusation of Bullying', 'category' => 'Bullying'],
            ['name' => 'Libel, Oral Defamation, or Cyber Libel', 'category' => 'Other'],
            ['name' => 'Alteration or Use of Falsified School Records or Credentials', 'category' => 'Other'],
            ['name' => 'Others', 'category' => 'Other'],
        ];
    }

    public static function sync(): void
    {
        $types = self::types();

        foreach ($types as $type) {
            $existing = DB::table('violation_types')
                ->whereRaw('LOWER(name) = ?', [strtolower($type['name'])])
                ->first();

            if ($existing) {
                DB::table('violation_types')
                    ->where('id', $existing->id)
                    ->update([
                        'name' => $type['name'],
                        'category' => $type['category'],
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);

                continue;
            }

            DB::table('violation_types')->insert([
                'name' => $type['name'],
                'category' => $type['category'],
                'description' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('violation_types')
            ->whereNotIn(
                DB::raw('LOWER(name)'),
                array_map('strtolower', array_column($types, 'name'))
            )
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);
    }
}
